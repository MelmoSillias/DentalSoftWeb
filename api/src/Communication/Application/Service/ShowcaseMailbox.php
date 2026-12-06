<?php

namespace App\Communication\Application\Service;

use App\Communication\Domain\Entity\ShowcaseMessage;
use App\Communication\Domain\Entity\ShowcaseMessageEntry;
use App\Settings\Domain\Entity\AppSetting;
use App\Settings\Application\Service\InternetFeaturesGate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Communication\Infrastructure\Integration\MailboxImapConnection;
use App\Communication\Infrastructure\Integration\MailboxSmtpClient;
use App\Communication\Infrastructure\Integration\MailboxTlsStream;
use App\Communication\Infrastructure\Security\MailboxCredentialCipher;
use App\Communication\Infrastructure\Security\MailboxHostPolicy;
use App\Communication\Infrastructure\Security\VitrineVoter;
use DirectoryTree\ImapEngine\Connection\Responses\Data\ListData;

final class ShowcaseMailbox
{
    private const SUBJECT = 'Nouvelle demande de rendez-vous';

    public function __construct(private EntityManagerInterface $em, private MailboxCredentialCipher $crypto,
        private NotificationService $notifications, private InternetFeaturesGate $internet,
        #[Autowire('%kernel.cache_dir%')] private string $cacheDir, private MailboxHostPolicy $hostPolicy, private MailboxSmtpClient $smtp) {}

    public function config(bool $secret = false): array
    {
        $value = $this->em->getRepository(AppSetting::class)->findOneBy(['keyName' => 'showcase_mailbox'])?->getValue() ?? [];
        if (!$secret) {
            $value['configured'] = $this->isConfigured($value);
            unset($value['password']);
        }
        return $value;
    }

    private function isConfigured(array $config): bool
    {
        return !empty($config['host']) && str_starts_with($config['password'] ?? '', 'gcm1:');
    }

    public function save(#[\SensitiveParameter] array $data): void
    {
        $old = $this->config(true);
        foreach (['host', 'email', 'username', 'password'] as $field) {
            if (isset($data[$field]) && (!is_string($data[$field]) || strlen($data[$field]) > ($field === 'password' ? 4096 : 254))) {
                throw new \InvalidArgumentException('Paramètres mail invalides ou trop longs.');
            }
        }
        $host = strtolower(trim($data['host'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $this->hostPolicy->assertAllowedName($host);
        if (!self::validEmail($email)) {
            throw new \InvalidArgumentException('Serveur IMAP ou adresse email invalide.');
        }
        $value = ['host' => $host, 'email' => $email, 'username' => trim((string) ($data['username'] ?? '')) ?: $email];
        if (preg_match('/[\x00-\x1f\x7f]/', $value['username'])) throw new \InvalidArgumentException('Identifiant IMAP invalide.');
        $password = $data['password'] ?? '';
        if ($password === '' && $this->credentialContext($old) !== $this->credentialContext($value)) {
            throw new \InvalidArgumentException('Ressaisissez le mot de passe lors d’un changement de serveur ou de compte.');
        }
        $value['password'] = $password !== '' ? $this->crypto->encrypt($password, $this->credentialContext($value)) : ($old['password'] ?? '');
        if (!$value['password']) { throw new \InvalidArgumentException('Mot de passe requis.'); }
        $connection = $this->connect($value);
        $connection->disconnect();
        $entry = $this->em->getRepository(AppSetting::class)->findOneBy(['keyName' => 'showcase_mailbox']) ?? (new AppSetting())->setKeyName('showcase_mailbox');
        $entry->setValue($value);
        $this->em->persist($entry);
        $this->em->flush();
    }

    private function connect(array $config): MailboxImapConnection
    {
        if (!$this->internet->isEnabled()) { throw new \RuntimeException($this->internet->disabledMessage()); }
        if (empty($config['host'])) { throw new \RuntimeException('Connectez d’abord l’email de contact.'); }
        $addresses = $this->hostPolicy->resolvePublicAddresses($config['host']);
        $password = $this->crypto->decrypt($config['password'], $this->credentialContext($config));
        if (preg_match('/[\x00-\x1f\x7f]/', $password)) { throw new \InvalidArgumentException('Mot de passe IMAP invalide.'); }
        $connection = new MailboxImapConnection(new MailboxTlsStream($addresses));
        try {
            $connection->connect($config['host'], 993, ['encryption' => 'tls', 'timeout' => 10]);
            $connection->login($config['username'], $password);
            $connection->examine('INBOX');
        } catch (\Throwable) {
            $connection->disconnect();
            throw new \RuntimeException('Connexion IMAP refusée. Vérifiez le serveur et les identifiants.');
        }
        return $connection;
    }

    private function credentialContext(array $config): string
    {
        return json_encode([$config['host'] ?? '', $config['username'] ?? '', $config['email'] ?? ''], JSON_THROW_ON_ERROR);
    }


    public static function validEmail(string $value): bool
    {
        return strlen($value) <= 254 && !preg_match('/[\x00-\x20\x7f]/', $value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function utf8(string $text, string $charset): string
    {
        try { return mb_convert_encoding($text, 'UTF-8', $charset === 'default' ? 'UTF-8' : $charset); }
        catch (\ValueError) { return mb_convert_encoding($text, 'UTF-8', 'UTF-8'); }
    }

    public static function isAppointmentSubject(string $subject): bool
    {
        return mb_stripos($subject, self::SUBJECT) !== false;
    }

    public static function isReplySubject(string $subject): bool
    {
        return preg_match('/^\s*re\s*:/i', $subject) === 1;
    }

    public static function normalizeMessageId(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!str_starts_with($value, '<')) {
            $value = '<'.$value;
        }
        if (!str_ends_with($value, '>')) {
            $value .= '>';
        }

        return preg_match('/^<[^<>\s]{1,252}>$/', $value) === 1 ? $value : null;
    }

    public static function generateMessageId(string $from): string
    {
        $domain = 'dentalsoft.local';
        $host = strrchr($from, '@');
        if (is_string($host) && preg_match('/^[A-Za-z0-9.-]{1,200}$/', substr($host, 1)) === 1) {
            $domain = substr($host, 1);
        }

        return '<'.bin2hex(random_bytes(16)).'@'.$domain.'>';
    }

    /**
     * @param list<string|null> $ids
     */
    public static function referencesHeader(array $ids): ?string
    {
        $clean = [];
        foreach ($ids as $id) {
            $normalized = self::normalizeMessageId((string) $id);
            if ($normalized !== null && !in_array($normalized, $clean, true)) {
                $clean[] = $normalized;
            }
        }
        while ($clean !== [] && strlen(implode(' ', $clean)) > 900) {
            array_shift($clean);
        }

        return $clean === [] ? null : implode(' ', $clean);
    }

    /**
     * @param list<array{id: int, sender: string, subject: string, status: string, rfcMessageIds: list<string>}> $candidates
     */
    public static function matchConversation(string $subject, string $sender, ?string $inReplyTo, array $candidates): ?int
    {
        if ($inReplyTo !== null && $inReplyTo !== '') {
            foreach ($candidates as $candidate) {
                if (in_array($inReplyTo, $candidate['rfcMessageIds'], true)) {
                    return $candidate['id'];
                }
            }
        }
        if (!self::isReplySubject($subject)) {
            return null;
        }
        $matches = [];
        foreach ($candidates as $candidate) {
            if (!in_array($candidate['status'], ['new', 'read'], true)) {
                continue;
            }
            if (mb_strtolower($candidate['sender']) !== mb_strtolower($sender)) {
                continue;
            }
            if ($candidate['subject'] !== '' && mb_stripos($subject, $candidate['subject']) !== false) {
                $matches[$candidate['id']] = true;
            }
        }
        $ids = array_keys($matches);

        return count($ids) === 1 ? $ids[0] : null;
    }

    private function textBody(MailboxImapConnection $connection, int $uid, ListData $part, string $wanted, string $number = '', int $depth = 0): string
    {
        if ($depth > 12) { return ''; }
        $first = $part->tokenAt(0);
        if ($first instanceof ListData) {
            $children = 0;
            while ($part->tokenAt($children) instanceof ListData) { ++$children; }
            // Multipart extensions follow the children, subtype and parameters.
            if (self::isAttachment($part->tokenAt($children + 2))) { return ''; }
            for ($i = 0; $i < min($children, 50); ++$i) {
                $section = $number === '' ? (string) ($i + 1) : $number.'.'.($i + 1);
                $text = $this->textBody($connection, $uid, $part->tokenAt($i), $wanted, $section, $depth + 1);
                if ($text !== '') { return $text; }
            }
            return '';
        }
        if (strtoupper(MailboxImapConnection::value($first)) !== 'TEXT'
            || strtoupper(MailboxImapConnection::value($part->tokenAt(1))) !== $wanted
            || self::isAttachment($part->tokenAt(9))) { return ''; }

        $text = $connection->readTextPart($uid, $number === '' ? 'TEXT' : $number);
        $text = match (strtoupper(MailboxImapConnection::value($part->tokenAt(5)))) {
            'BASE64' => base64_decode($text) ?: '',
            'QUOTED-PRINTABLE' => quoted_printable_decode($text),
            default => $text,
        };
        $params = $part->tokenAt(2);
        $charset = $params instanceof ListData ? ($params->toKeyValuePairs()['charset'] ?? '') : '';
        $text = $this->utf8($text, $charset !== '' ? $charset : 'UTF-8');
        if ($wanted === 'HTML') {
            $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $text) ?? '';
            $text = html_entity_decode(strip_tags(preg_replace('/<\/(p|div|tr)>|<br\s*\/?>/i', "\n", $text) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return mb_substr($text, 0, 100000, 'UTF-8');
    }

    private static function isAttachment(mixed $disposition): bool
    {
        return $disposition instanceof ListData && strtoupper(MailboxImapConnection::value($disposition->tokenAt(0))) === 'ATTACHMENT';
    }

    private function readMailbox(callable $read): mixed
    {
        try { return $read(); }
        catch (\Throwable) { throw new \RuntimeException('Impossible de lire la boîte mail.'); }
    }

    public function sync(bool $background = false): int
    {
        if ($background && !$this->internet->isEnabled()) {
            return 0;
        }

        $lock = fopen($this->cacheDir.'/showcase-mailbox.lock', 'c');
        if (!$lock) { throw new \RuntimeException('Impossible de verrouiller la synchronisation.'); }
        if (!flock($lock, LOCK_EX | LOCK_NB, $wouldBlock)) {
            fclose($lock);
            if ($wouldBlock && $background) { return 0; }
            throw new \RuntimeException($wouldBlock ? 'Une synchronisation est déjà en cours.' : 'Impossible de verrouiller la synchronisation.');
        }
        try {
            $config = $this->config(true);
            if ($background && !$this->isConfigured($config)) { return 0; }
            return $this->import($config);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function import(array $config): int
    {
        $connection = $this->connect($config);
        $count = 0;
        try {
            $validity = $this->readMailbox($connection->uidValidity(...));
            $cursorKey = 'showcase_cursor_'.substr(hash('sha256', $this->credentialContext($config).'|'.$validity), 0, 64);
            $checkpoint = $this->em->getRepository(AppSetting::class)->findOneBy(['keyName' => $cursorKey]) ?? (new AppSetting())->setKeyName($cursorKey);
            $lastUid = (int) ($checkpoint->getValue()['uid'] ?? 0);
            $cursor = $lastUid;
            $uids = $this->readMailbox(fn () => $connection->searchAfter($lastUid, self::SUBJECT));
            [$byId, $candidates, $knownExternal] = $this->conversationIndex();
            $processed = 0;
            $deadline = microtime(true) + 45;
            foreach ($uids as $uid) {
                if ($uid <= $lastUid) continue; // IMAP n:* may include n-1 when the mailbox has no new messages.
                if ($processed >= 50 || microtime(true) >= $deadline) break;
                $cursor = $uid;
                ++$processed;
                $key = hash('sha256', $config['host'].'|'.$config['username'].'|'.$validity.'|'.$uid);
                if (isset($knownExternal[$key])) { continue; }
                $metadata = $this->readMailbox(fn () => $connection->messageMetadata($uid));
                if ($metadata === null || !self::isAppointmentSubject($metadata['subject']) || !self::validEmail($metadata['sender'])) { continue; }
                $metadata['subject'] = mb_substr($this->utf8($metadata['subject'], 'UTF-8'), 0, 500, 'UTF-8');
                $rfcId = self::normalizeMessageId($metadata['messageId']);
                $inReplyTo = self::normalizeMessageId($metadata['inReplyTo']);
                if ($rfcId !== null && self::matchConversation('', '', $rfcId, $candidates) !== null) { continue; }
                $body = $this->readMailbox(fn () => $this->textBody($connection, $uid, $metadata['structure'], 'PLAIN')
                    ?: $this->textBody($connection, $uid, $metadata['structure'], 'HTML'));
                $targetId = self::matchConversation($metadata['subject'], $metadata['sender'], $inReplyTo, $candidates);
                if ($targetId !== null && isset($byId[$targetId])) {
                    $message = $byId[$targetId];
                    $entry = $this->inboundEntry($metadata, $body, $key, $rfcId, $inReplyTo);
                    $message->addEntry($entry);
                    if ($message->status === 'read' || $message->status === 'handled') { $message->status = 'new'; }
                    $this->em->persist($entry);
                    $this->em->flush();
                    $this->remember($candidates, $knownExternal, $message, $key, $rfcId);
                    $this->notifications->notifyRoles(VitrineVoter::ROLES, 'Nouvelle réponse sur une demande de rendez-vous.', '/vitrine/messagerie?message='.$message->id);
                    ++$count;
                    continue;
                }
                $message = new ShowcaseMessage();
                $message->externalId = $key;
                $message->sender = $metadata['sender'];
                $message->subject = $metadata['subject'];
                $message->body = $body;
                $message->receivedAt = $metadata['receivedAt'];
                $message->rfcMessageId = $rfcId;
                $message->addEntry($this->inboundEntry($metadata, $body, null, null, $inReplyTo));
                $this->em->persist($message);
                $this->em->flush();
                $byId[(int) $message->id] = $message;
                $knownExternal[$key] = true;
                $candidates[] = [
                    'id' => (int) $message->id,
                    'sender' => $message->sender,
                    'subject' => $message->subject,
                    'status' => $message->status,
                    'rfcMessageIds' => $rfcId === null ? [] : [$rfcId],
                ];
                $this->notifications->notifyRoles(VitrineVoter::ROLES, 'Nouvelle demande de rendez-vous reçue.', '/vitrine/messagerie?message='.$message->id);
                ++$count;
            }
            if ($cursor > $lastUid) {
                $checkpoint->setValue(['uid' => $cursor]);
                $this->em->persist($checkpoint);
                $this->em->flush();
            }
        } finally { $connection->disconnect(); }
        return $count;
    }

    /**
     * The reply points at the latest incoming message, even when a later outbound id exists.
     *
     * @return array{inReplyTo: ?string, references: ?string, inboundIds: list<string>}
     */
    public static function replyThreading(ShowcaseMessage $message): array
    {
        $ids = [];
        $inbound = [];
        $rootId = self::normalizeMessageId($message->rfcMessageId ?? '');
        if ($rootId !== null) {
            $ids[] = $rootId;
            $inbound[] = $rootId;
        }
        foreach ($message->orderedEntries() as $entry) {
            if ($entry->channel !== 'email') {
                continue;
            }
            $id = self::normalizeMessageId($entry->rfcMessageId ?? '');
            if ($id === null) {
                continue;
            }
            $ids[] = $id;
            if ($entry->direction === 'in') {
                $inbound[] = $id;
            }
        }
        $parent = $inbound !== [] ? $inbound[array_key_last($inbound)] : ($ids === [] ? null : $ids[array_key_last($ids)]);

        return [
            'inReplyTo' => $parent,
            'references' => self::referencesHeader($ids),
            'inboundIds' => array_values(array_unique($inbound)),
        ];
    }

    /** @return array{rfcMessageId: string, inReplyTo: ?string, from: string, copiedToMailbox: bool, answered: bool, warning: ?string} */
    public function sendEmail(ShowcaseMessage $message, string $body): array
    {
        if (!$this->internet->isEnabled()) { throw new \RuntimeException($this->internet->disabledMessage()); }
        $config = $this->config(true);
        $from = $config['email'] ?? '';
        if (!self::validEmail($from) || !self::validEmail($message->sender)) { throw new \RuntimeException('Envoi email impossible : l’adresse du cabinet ou celle du patient est invalide.'); }
        if (!$this->isConfigured($config)) { throw new \RuntimeException('Envoi email impossible : l’email de contact n’est pas connecté. Un administrateur doit l’enregistrer dans Messagerie.'); }
        $password = $this->crypto->decrypt($config['password'], $this->credentialContext($config));
        $threading = self::replyThreading($message);
        $messageId = self::generateMessageId($from);
        $subject = mb_encode_mimeheader('Re: '.preg_replace('/[\x00-\x1f\x7f]/', '', $message->subject), 'UTF-8');
        $rfc822 = $this->smtp->send($config['host'], $config['username'], $password, $from, $message->sender, $subject, $body, $messageId, $threading['inReplyTo'], $threading['references']);
        $filed = $this->fileInMailbox($config, $rfc822, $messageId, $threading['inboundIds']);

        return [
            'rfcMessageId' => $messageId,
            'inReplyTo' => $threading['inReplyTo'],
            'from' => $from,
            'copiedToMailbox' => $filed['copied'],
            'answered' => $filed['answered'],
            'warning' => self::replyWarning($filed['copied'], $filed['answered'], $threading['inReplyTo']),
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string> $inboundIds
     * @return array{copied: bool, answered: bool}
     */
    private function fileInMailbox(array $config, string $rfc822, string $messageId, array $inboundIds): array
    {
        try {
            $connection = $this->connect($config);
        } catch (\Throwable) {
            return ['copied' => false, 'answered' => false];
        }
        $copied = false;
        $answered = false;
        try {
            try {
                $folder = $connection->sentFolder();
                if ($folder !== null) {
                    $connection->storeReply($folder, $rfc822, $messageId);
                    $copied = true;
                }
            } catch (\Throwable) {
                $copied = false;
            }
            try {
                if ($inboundIds !== []) {
                    $answered = $connection->markAnswered($inboundIds);
                }
            } catch (\Throwable) {
                $answered = false;
            }
        } finally {
            $connection->disconnect();
        }

        return ['copied' => $copied, 'answered' => $answered];
    }

    private static function replyWarning(bool $copied, bool $answered, ?string $inReplyTo): ?string
    {
        if (!$copied && $inReplyTo !== null && !$answered) {
            return 'Email envoyé au patient, mais la boîte d’origine n’a ni la copie ni le marquage de réponse sur le message reçu.';
        }
        if (!$copied) {
            return 'Email envoyé au patient, mais la copie n’a pas été enregistrée dans le dossier Envoyés de la boîte.';
        }
        if ($inReplyTo !== null && !$answered) {
            return 'Email enregistré dans Envoyés, mais le message reçu n’a pas été marqué comme répondu.';
        }

        return null;
    }

    /**
     * @param array{subject: string, sender: string, receivedAt: \DateTimeImmutable} $metadata
     */
    private function inboundEntry(array $metadata, string $body, ?string $externalId, ?string $rfcId, ?string $inReplyTo): ShowcaseMessageEntry
    {
        $entry = new ShowcaseMessageEntry();
        $entry->direction = 'in';
        $entry->channel = 'email';
        $entry->body = $body;
        $entry->occurredAt = $metadata['receivedAt'];
        $entry->sender = $metadata['sender'];
        $entry->recipient = '';
        $entry->externalId = $externalId;
        $entry->rfcMessageId = $rfcId;
        $entry->inReplyTo = $inReplyTo;

        return $entry;
    }

    /**
     * @return array{0: array<int, ShowcaseMessage>, 1: list<array{id: int, sender: string, subject: string, status: string, rfcMessageIds: list<string>}>, 2: array<string, true>}
     */
    private function conversationIndex(): array
    {
        /** @var list<ShowcaseMessage> $messages */
        $messages = $this->em->createQueryBuilder()
            ->select('m', 'e')
            ->from(ShowcaseMessage::class, 'm')
            ->leftJoin('m.entries', 'e')
            ->getQuery()
            ->getResult();
        $byId = [];
        $candidates = [];
        $knownExternal = [];
        foreach ($messages as $message) {
            $byId[(int) $message->id] = $message;
            $knownExternal[$message->externalId] = true;
            $rfcIds = [];
            $rootId = self::normalizeMessageId($message->rfcMessageId ?? '');
            if ($rootId !== null) { $rfcIds[] = $rootId; }
            foreach ($message->orderedEntries() as $entry) {
                if ($entry->externalId !== null) { $knownExternal[$entry->externalId] = true; }
                $id = self::normalizeMessageId($entry->rfcMessageId ?? '');
                if ($id !== null) { $rfcIds[] = $id; }
            }
            $candidates[] = [
                'id' => (int) $message->id,
                'sender' => $message->sender,
                'subject' => $message->subject,
                'status' => $message->status,
                'rfcMessageIds' => array_values(array_unique($rfcIds)),
            ];
        }

        return [$byId, $candidates, $knownExternal];
    }

    /**
     * @param list<array{id: int, sender: string, subject: string, status: string, rfcMessageIds: list<string>}> $candidates
     * @param array<string, true> $knownExternal
     */
    private function remember(array &$candidates, array &$knownExternal, ShowcaseMessage $message, string $externalId, ?string $rfcId): void
    {
        $knownExternal[$externalId] = true;
        foreach ($candidates as $index => $candidate) {
            if ($candidate['id'] !== $message->id) { continue; }
            $candidate['status'] = $message->status;
            if ($rfcId !== null && !in_array($rfcId, $candidate['rfcMessageIds'], true)) {
                $candidate['rfcMessageIds'][] = $rfcId;
            }
            $candidates[$index] = $candidate;
            return;
        }
    }
}

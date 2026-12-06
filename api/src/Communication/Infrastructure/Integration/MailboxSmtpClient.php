<?php

namespace App\Communication\Infrastructure\Integration;

use App\Communication\Infrastructure\Security\MailboxHostPolicy;

final class MailboxSmtpClient
{
    public function __construct(private readonly MailboxHostPolicy $hosts) {}

    public function send(
        string $imapHost,
        string $username,
        #[\SensitiveParameter] string $password,
        string $from,
        string $to,
        string $subject,
        string $body,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $references = null,
    ): string {
        if (preg_match('/[\x00-\x1f\x7f]/', $username.$password)) {
            throw new MailboxSmtpException('Envoi email impossible : l’identifiant ou le mot de passe de la boîte contient des caractères interdits. Reconnectez l’email de contact.', true);
        }
        if (strlen(base64_encode($username)) > 900 || strlen(base64_encode($password)) > 900) {
            throw new MailboxSmtpException('Envoi email impossible : le mot de passe est trop long pour l’authentification SMTP. Utilisez un mot de passe d’application.', true);
        }

        try {
            $smtpHost = $this->hosts->smtpHostFor($imapHost);
            $addresses = $this->hosts->resolveSmtpAddresses($imapHost);
        } catch (\InvalidArgumentException $error) {
            throw new MailboxSmtpException('Envoi email impossible : '.$error->getMessage(), true);
        }
        $failures = [];
        foreach ([587 => false, 465 => true] as $port => $implicitTls) {
            try {
                $link = $this->connect($addresses, $smtpHost, $port, $implicitTls);
            } catch (MailboxSmtpException $error) {
                $failures[] = 'port '.$port.' : '.$error->getMessage();
                continue;
            }
            try {
                return $this->deliver($link, $implicitTls, $username, $password, $from, $to, $subject, $body, $messageId, $inReplyTo, $references);
            } catch (MailboxSmtpException $error) {
                if ($error->definite) {
                    throw $error;
                }
                $failures[] = 'port '.$port.' : '.$error->getMessage();
            } finally {
                $link->close();
            }
        }

        throw new MailboxSmtpException(
            'Envoi email impossible : le serveur SMTP '.$smtpHost.' n’a pas accepté la connexion ('.implode(' ; ', $failures).'). '
            .'L’envoi utilise le compte mail connecté, sur les ports 587 (STARTTLS) ou 465 (TLS). Vérifiez que ce serveur autorise l’envoi et que ces ports sortants sont ouverts.'
        );
    }

    public function deliver(
        MailboxSmtpLink $link,
        bool $implicitTls,
        string $username,
        #[\SensitiveParameter] string $password,
        string $from,
        string $to,
        string $subject,
        string $body,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $references = null,
    ): string {
        $this->expect($link, 220, 'Le serveur SMTP n’a pas envoyé de message d’accueil.');
        $hello = $this->command($link, 'EHLO dentalsoft');
        if (!$implicitTls) {
            if (!preg_match('/STARTTLS/i', $hello[1])) {
                throw new MailboxSmtpException('le serveur n’annonce pas STARTTLS. La connexion en clair est refusée.');
            }
            $this->command($link, 'STARTTLS', 220, 'Le serveur SMTP a refusé le passage en TLS.');
            $link->enableTls();
            $this->command($link, 'EHLO dentalsoft');
        }

        $auth = $this->command($link, 'AUTH LOGIN');
        if (in_array($auth[0], [502, 504, 530], true)) {
            $this->command($link, 'AUTH PLAIN '.base64_encode("\0".$username."\0".$password), 235, $this->authMessage());
        } else {
            if ($auth[0] !== 334) {
                throw new MailboxSmtpException($this->authMessage(), true);
            }
            $this->command($link, base64_encode($username), 334, $this->authMessage());
            $this->command($link, base64_encode($password), 235, $this->authMessage());
        }

        try {
            $this->command($link, 'MAIL FROM:<'.$from.'>', 250, 'Envoi email refusé : le serveur SMTP n’accepte pas l’expéditeur '.$from.'. Autorisez cette adresse sur le compte mail connecté.', true);
            $this->command($link, 'RCPT TO:<'.$to.'>', 250, 'Envoi email refusé : le serveur SMTP n’accepte pas le destinataire '.$to.'. Vérifiez l’adresse email du patient.', true);
            $this->command($link, 'DATA', 354, 'Envoi email refusé : le serveur SMTP n’accepte pas le contenu du message.', true);
            $message = $this->rfc822($from, $to, $subject, $body, $messageId, $inReplyTo, $references);
            $link->write($this->smtpPayload($message));
            $this->expect($link, 250, 'Envoi email refusé : le serveur SMTP a rejeté le message après réception du contenu.', true);

            return $message;
        } catch (MailboxSmtpException $error) {
            if ($error->definite) {
                throw $error;
            }
            throw new MailboxSmtpException($error->getMessage(), true);
        }
    }

    /** @param list<string> $addresses */
    private function connect(array $addresses, string $host, int $port, bool $implicitTls): MailboxSmtpLink
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'SNI_enabled' => true,
            'allow_self_signed' => false,
        ]]);
        $deadline = hrtime(true) / 1e9 + 12;
        $scheme = $implicitTls ? 'tls' : 'tcp';
        foreach ($addresses as $ip) {
            $remaining = $deadline - hrtime(true) / 1e9;
            if ($remaining <= 0) {
                break;
            }
            $address = str_contains($ip, ':') ? '['.$ip.']' : $ip;
            $stream = @stream_socket_client($scheme.'://'.$address.':'.$port, $errno, $error, $remaining, STREAM_CLIENT_CONNECT, $context);
            if (is_resource($stream)) {
                stream_set_timeout($stream, 12);
                return new MailboxSmtpSocket($stream);
            }
        }

        throw new MailboxSmtpException('aucune connexion');
    }

    /** @return array{0: int, 1: string} */
    private function command(MailboxSmtpLink $link, string $command, ?int $expected = null, string $failure = '', bool $definite = false): array
    {
        $link->write($command."\r\n");
        $response = $this->read($link);
        if ($expected !== null && $response[0] !== $expected) {
            throw new MailboxSmtpException($this->withReply($failure, $response), $definite || $this->isAuthFailure($failure));
        }
        return $response;
    }

    private function expect(MailboxSmtpLink $link, int $expected, string $failure, bool $definite = false): void
    {
        $response = $this->read($link);
        if ($response[0] !== $expected) {
            throw new MailboxSmtpException($this->withReply($failure, $response), $definite);
        }
    }

    /** @return array{0: int, 1: string} */
    private function read(MailboxSmtpLink $link): array
    {
        $code = 0;
        $text = [];
        do {
            $line = rtrim($link->readLine(), "\r\n");
            if (!preg_match('/^(\d{3})([ -])(.*)$/', $line, $match)) {
                throw new MailboxSmtpException('Réponse SMTP illisible.');
            }
            $code = (int) $match[1];
            $text[] = $match[3];
        } while ($match[2] === '-');

        return [$code, implode(' ', $text)];
    }

    public function rfc822(string $from, string $to, string $subject, string $body, ?string $messageId = null, ?string $inReplyTo = null, ?string $references = null, ?\DateTimeImmutable $date = null): string
    {
        $subject = str_replace(["\r", "\n"], '', $subject);
        $text = str_replace(["\r\n", "\r"], "\n", $body);
        $encoded = quoted_printable_encode($text);
        $date ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $threading = '';
        foreach (['Message-ID' => $messageId, 'In-Reply-To' => $inReplyTo, 'References' => $references] as $name => $value) {
            $clean = self::headerValue($value);
            if ($clean !== null) {
                $threading .= $name.': '.$clean."\r\n";
            }
        }

        return 'Date: '.$date->format('D, d M Y H:i:s O')."\r\n"
            .'From: '.$from."\r\n"
            .'To: '.$to."\r\n"
            .'Subject: '.$subject."\r\n"
            .$threading
            ."MIME-Version: 1.0\r\n"
            ."Content-Type: text/plain; charset=UTF-8\r\n"
            ."Content-Transfer-Encoding: quoted-printable\r\n"
            ."\r\n"
            .$encoded
            ."\r\n";
    }

    private function smtpPayload(string $message): string
    {
        $stuffed = preg_replace('/^\./m', '..', $message) ?? $message;

        return $stuffed.".\r\n";
    }

    private static function headerValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1f\x7f]/', '', $value) ?? '');

        return $value === '' ? null : $value;
    }

    /** @param array{0: int, 1: string} $response */
    private function withReply(string $failure, array $response): string
    {
        $reply = trim(preg_replace('/\s+/', ' ', preg_replace('/[\x00-\x1f\x7f]/', ' ', $response[1]) ?? '') ?? '');
        if ($reply === '') {
            return $failure;
        }

        return $failure.' Réponse du serveur ('.$response[0].') : '.mb_substr($reply, 0, 160).'.';
    }

    private function authMessage(): string
    {
        return 'Envoi email refusé : le serveur SMTP n’a pas accepté l’identifiant ou le mot de passe. Reconnectez l’email de contact avec un mot de passe d’application autorisé à envoyer.';
    }

    private function isAuthFailure(string $failure): bool
    {
        return str_contains($failure, 'mot de passe');
    }
}

final class MailboxSmtpSocket implements MailboxSmtpLink
{
    /** @param resource $stream */
    public function __construct(private $stream) {}

    public function readLine(): string
    {
        $line = fgets($this->stream, 2048);
        if (!is_string($line)) {
            throw new MailboxSmtpException('Le serveur SMTP a fermé la connexion avant la fin de l’envoi.');
        }
        if (!str_ends_with($line, "\n")) {
            throw new MailboxSmtpException('Réponse SMTP trop longue.');
        }

        return $line;
    }

    public function write(string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = fwrite($this->stream, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new MailboxSmtpException('Envoi SMTP interrompu.');
            }
            $offset += $written;
        }
    }

    public function enableTls(): void
    {
        if (stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            throw new MailboxSmtpException('Le serveur SMTP a refusé le chiffrement TLS.');
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            @fwrite($this->stream, "QUIT\r\n");
            fclose($this->stream);
        }
    }
}

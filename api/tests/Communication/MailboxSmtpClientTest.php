<?php

namespace App\Tests\Communication;

use App\Communication\Infrastructure\Integration\MailboxSmtpClient;
use App\Communication\Infrastructure\Integration\MailboxSmtpException;
use App\Communication\Infrastructure\Integration\MailboxSmtpLink;
use App\Communication\Infrastructure\Security\MailboxHostPolicy;
use PHPUnit\Framework\TestCase;

final class MailboxSmtpClientTest extends TestCase
{
    public function testImapHostSelectsItsSmtpCounterpartAndOtherHostsStayPut(): void
    {
        $policy = new MailboxHostPolicy(['imap.example.org', 'mail.example.org']);
        self::assertSame('smtp.example.org', $policy->smtpHostFor('imap.example.org'));
        self::assertSame('mail.example.org', $policy->smtpHostFor('mail.example.org'));
    }

    public function testAuthenticatedDeliveryUsesLoginAndStuffsALeadingDot(): void
    {
        $link = new ScriptedSmtpLink([
            "220 ready\r\n",
            "250-smtp.example.org\r\n",
            "250 AUTH LOGIN\r\n",
            "334 VXNlcm5hbWU6\r\n",
            "334 UGFzc3dvcmQ6\r\n",
            "235 accepted\r\n",
            "250 sender\r\n",
            "250 recipient\r\n",
            "354 go ahead\r\n",
            "250 queued\r\n",
        ]);
        $client = new MailboxSmtpClient(new MailboxHostPolicy(['imap.example.org']));
        $raw = $client->rfc822('contact@example.org', 'patient@example.org', 'Re: demande', '.bonjour', '<new@example.org>', '<parent@example.org>');
        self::assertStringContainsString("\r\n.bonjour\r\n", $raw);
        self::assertStringNotContainsString('..bonjour', $raw);
        self::assertStringContainsString('In-Reply-To: <parent@example.org>', $raw);
        self::assertStringContainsString('Date: ', $raw);
        $client->deliver($link, true, 'contact@example.org', 'app-password', 'contact@example.org', 'patient@example.org', 'Re: demande', ".bonjour");

        $sent = implode("\n", $link->commands);
        self::assertStringContainsString("AUTH LOGIN\n".base64_encode('contact@example.org')."\n".base64_encode('app-password'), $sent);
        self::assertStringContainsString('..bonjour', $sent);
        self::assertStringNotContainsString("\n.bonjour", $sent);
    }

    public function testDeliveryAddsThreadingHeadersAndStripsInjectedBreaks(): void
    {
        $link = new ScriptedSmtpLink([
            "220 ready\r\n",
            "250 AUTH LOGIN\r\n",
            "334 VXNlcm5hbWU6\r\n",
            "334 UGFzc3dvcmQ6\r\n",
            "235 accepted\r\n",
            "250 sender\r\n",
            "250 recipient\r\n",
            "354 go ahead\r\n",
            "250 queued\r\n",
        ]);
        $client = new MailboxSmtpClient(new MailboxHostPolicy(['imap.example.org']));
        $client->deliver(
            $link,
            true,
            'contact@example.org',
            'app-password',
            'contact@example.org',
            'patient@example.org',
            'Re: demande',
            'bonjour',
            "<abc@example.org>\r\nBcc: evil@example.org",
            '<parent@example.org>',
            '<root@example.org> <parent@example.org>',
        );

        $sent = implode("\n", $link->commands);
        self::assertStringContainsString('Message-ID: <abc@example.org>Bcc: evil@example.org', $sent);
        self::assertStringContainsString('In-Reply-To: <parent@example.org>', $sent);
        self::assertStringContainsString('References: <root@example.org> <parent@example.org>', $sent);
        self::assertNotContains('Bcc: evil@example.org', $link->commands);
    }

    public function testPlainSessionWithoutStartTlsIsRetriedOnTheOtherPort(): void
    {
        $link = new ScriptedSmtpLink(["220 ready\r\n", "250 PIPELINING\r\n"]);
        $client = new MailboxSmtpClient(new MailboxHostPolicy(['mail.example.org']));
        try {
            $client->deliver($link, false, 'contact@example.org', 'secret', 'contact@example.org', 'patient@example.org', 'Re: demande', 'bonjour');
            self::fail('Connexion sans STARTTLS acceptée.');
        } catch (MailboxSmtpException $error) {
            self::assertFalse($error->definite);
            self::assertStringContainsString('STARTTLS', $error->getMessage());
        }
    }

    public function testRejectedPasswordIsADefiniteError(): void
    {
        $link = new ScriptedSmtpLink([
            "220 ready\r\n",
            "250 AUTH LOGIN\r\n",
            "334 user\r\n",
            "535 bad credentials\r\n",
        ]);
        $client = new MailboxSmtpClient(new MailboxHostPolicy(['mail.example.org']));
        try {
            $client->deliver($link, true, 'contact@example.org', 'secret', 'contact@example.org', 'patient@example.org', 'Re: demande', 'bonjour');
            self::fail('Mot de passe refusé accepté.');
        } catch (MailboxSmtpException $error) {
            self::assertTrue($error->definite);
            self::assertStringContainsString('mot de passe', $error->getMessage());
            self::assertStringContainsString('535', $error->getMessage());
        }
    }
}

final class ScriptedSmtpLink implements MailboxSmtpLink
{
    /** @var list<string> */
    public array $commands = [];

    /** @param list<string> $lines */
    public function __construct(private array $lines) {}

    public function readLine(): string
    {
        $line = array_shift($this->lines);
        if ($line === null) {
            throw new MailboxSmtpException('Fin de script.');
        }
        return $line;
    }

    public function write(string $data): void
    {
        foreach (explode("\r\n", rtrim($data, "\r\n")) as $line) {
            $this->commands[] = $line;
        }
    }

    public function enableTls(): void {}

    public function close(): void {}
}

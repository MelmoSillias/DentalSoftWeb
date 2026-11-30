<?php

namespace App\Communication\Infrastructure\Integration;

interface MailboxSmtpLink
{
    public function readLine(): string;

    public function write(string $data): void;

    public function enableTls(): void;

    public function close(): void;
}

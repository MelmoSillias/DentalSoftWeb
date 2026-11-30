<?php

namespace App\Communication\Infrastructure\Integration;

final class MailboxSmtpException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $definite = false)
    {
        parent::__construct($message);
    }
}

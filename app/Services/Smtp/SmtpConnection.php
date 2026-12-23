<?php

namespace App\Services\Smtp;

interface SmtpConnection
{
    public function writeCommand(string $command): bool;

    public function readResponse(): array;

    public function close(): void;
}
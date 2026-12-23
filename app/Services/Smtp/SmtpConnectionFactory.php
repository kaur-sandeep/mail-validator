<?php

namespace App\Services\Smtp;

interface SmtpConnectionFactory
{
    public function connect(string $host, int $port, int $connectionTimeout, int $readTimeout): array;
}
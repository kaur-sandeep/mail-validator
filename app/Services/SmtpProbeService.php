<?php

namespace App\Services;

use App\Services\Smtp\SmtpConnection;
use App\Services\Smtp\SmtpConnectionFactory;
use Illuminate\Support\Facades\RateLimiter;

class SmtpProbeService
{
    public function __construct(private readonly SmtpConnectionFactory $connections) {}

    public function verify(string $email, array $mxHosts): array
    {
        if (! config('verification.smtp_enabled')) {
            return $this->result('not_checked', 'SMTP probing is disabled.', ['smtp_enabled' => false]);
        }

        $mailFrom = (string) config('verification.smtp_mail_from');
        if (filter_var($mailFrom, FILTER_VALIDATE_EMAIL) === false) {
            return $this->result('unknown', 'Configure a domain-controlled VERIFICATION_SMTP_MAIL_FROM address before enabling SMTP probes.', ['mail_from_configured' => false]);
        }
        $heloDomain = (string) config('verification.smtp_helo_domain');
        if (preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/D', $heloDomain) !== 1 || str_contains($heloDomain, '..')) {
            return $this->result('unknown', 'VERIFICATION_SMTP_HELO_DOMAIN must be a hostname without whitespace or command separators.', ['helo_domain_valid' => false]);
        }
        if ($mxHosts === []) {
            return $this->result('unknown', 'No MX hosts are available for SMTP probing.', ['mx_hosts' => []]);
        }

        $last = $this->result('unknown', 'No MX host returned a usable SMTP response.');
        $attempts = min(3, max(0, (int) config('verification.smtp_retries'))) + 1;

        foreach (array_slice($mxHosts, 0, 3) as $host) {
            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                $rateKey = 'verification:smtp:global';
                $limit = max(1, (int) config('verification.smtp_max_checks_per_minute'));
                if (RateLimiter::tooManyAttempts($rateKey, $limit)) {
                    return $this->result('unknown', 'The local SMTP probe rate limit was reached; retry after the indicated delay.', ['retry_after_seconds' => RateLimiter::availableIn($rateKey), 'mx_host' => $host]);
                }
                RateLimiter::hit($rateKey, 60);

                $probe = $this->probeHost($host, $email, $mailFrom);
                $probe['metadata'] = array_merge($probe['metadata'] ?? [], ['mx_host' => $host, 'attempt' => $attempt]);
                $last = $probe;

                if ($probe['status'] === 'accepted' || $probe['status'] === 'rejected' || $probe['status'] === 'not_checked') {
                    return $probe;
                }

                if ($probe['status'] === 'temporary' && $attempt < $attempts) {
                    $delay = min(30, max(1, (int) config('verification.smtp_retry_delay_seconds', 5)));
                    usleep($delay * 1_000_000 * $attempt);
                }

                if ($probe['status'] === 'blocked' || ($probe['status'] === 'temporary' && $attempt === $attempts)) {
                    break;
                }
            }
        }

        if (in_array($last['status'], ['blocked', 'temporary'], true)) {
            $last['metadata'] = array_merge($last['metadata'] ?? [], ['probe_outcome' => $last['status']]);
            $last['status'] = 'unknown';
            $last['is_conclusive'] = false;
            $last['response_message'] .= ' Mailbox status remains unconfirmed.';
        }

        return $last;
    }

    private function probeHost(string $host, string $email, string $mailFrom): array
    {
        $connect = $this->connections->connect(
            $host,
            (int) config('verification.smtp_port'),
            (int) config('verification.smtp_connection_timeout'),
            (int) config('verification.smtp_timeout'),
        );
        $connection = $connect['connection'] ?? null;

        if (! $connection instanceof SmtpConnection) {
            return $this->result(
                ($connect['timed_out'] ?? false) ? 'temporary' : 'blocked',
                ($connect['error']['message'] ?? 'Connection failed.'),
                ['connection_error' => $connect['error'] ?? null, 'timed_out' => $connect['timed_out'] ?? false],
            );
        }

        $final = $this->result('unknown', 'SMTP conversation did not complete.');
        try {
            $greeting = $connection->readResponse();
            if (($greeting['code'] ?? null) !== 220) {
                return $this->responseResult($greeting, $this->failureStatus($greeting), false, 'SMTP server did not provide a 220 greeting.');
            }

            $heloDomain = (string) config('verification.smtp_helo_domain');
            $ehlo = $this->command($connection, 'EHLO '.$heloDomain);
            if (($ehlo['code'] ?? 0) < 200 || ($ehlo['code'] ?? 0) >= 300) {
                if (in_array($ehlo['code'] ?? null, [500, 502, 504], true)) {
                    $ehlo = $this->command($connection, 'HELO '.$heloDomain);
                }
                if (($ehlo['code'] ?? 0) < 200 || ($ehlo['code'] ?? 0) >= 300) {
                    return $this->responseResult($ehlo, $this->failureStatus($ehlo), false, 'SMTP EHLO/HELO was refused.');
                }
            }

            $mail = $this->command($connection, 'MAIL FROM:<'.$mailFrom.'>');
            if (($mail['code'] ?? 0) < 200 || ($mail['code'] ?? 0) >= 300) {
                return $this->responseResult($mail, $this->failureStatus($mail), false, 'SMTP MAIL FROM was refused.');
            }

            $recipient = $this->command($connection, 'RCPT TO:<'.$email.'>');
            $code = (int) ($recipient['code'] ?? 0);
            if ($code >= 200 && $code < 300) {
                $final = $this->responseResult($recipient, 'accepted', false, 'SMTP accepted RCPT TO, which is not proof that the mailbox exists.');
            } elseif ($code >= 400 && $code < 500) {
                $final = $this->responseResult($recipient, 'temporary', false, 'SMTP returned a temporary recipient response.');
            } elseif ($this->isExplicitMailboxRejection($recipient)) {
                $final = $this->responseResult($recipient, 'rejected', true, 'SMTP returned an explicit mailbox-unavailable response; provider policy can still affect this result.');
            } else {
                $final = $this->responseResult($recipient, 'blocked', false, 'SMTP refused or obscured recipient verification.');
            }
        } catch (\Throwable $exception) {
            $final = $this->result('temporary', 'SMTP conversation failed.', ['exception' => class_basename($exception), 'message' => mb_substr($exception->getMessage(), 0, 300)]);
        } finally {
            try {
                $connection->writeCommand('QUIT');
            } catch (\Throwable) {
            }
            $connection->close();
        }

        return $final;
    }

    private function command(SmtpConnection $connection, string $command): array
    {
        if (! $connection->writeCommand($command)) {
            return ['code' => null, 'message' => '', 'error' => 'socket_write_failed'];
        }

        return $connection->readResponse();
    }

    private function responseResult(array $response, string $status, bool $conclusive, string $explanation): array
    {
        return [
            'status' => $status,
            'source' => 'php_stream_socket_client',
            'verified_at' => now(),
            'response_code' => $response['code'] ?? null,
            'response_message' => trim(($response['message'] ?? '').' '.$explanation),
            'error_details' => ! empty($response['error']) ? ['error' => $response['error'], 'explanation' => $explanation] : null,
            'is_conclusive' => $conclusive,
            'metadata' => ['explanation' => $explanation],
        ];
    }

    private function result(string $status, string $message, ?array $error = null): array
    {
        return [
            'status' => $status,
            'source' => 'php_stream_socket_client',
            'verified_at' => now(),
            'response_code' => null,
            'response_message' => $message,
            'error_details' => $error,
            'is_conclusive' => false,
            'metadata' => [],
        ];
    }

    private function isExplicitMailboxRejection(array $response): bool
    {
        if (($response['code'] ?? null) !== 550) {
            return false;
        }

        $message = strtolower((string) ($response['message'] ?? ''));

        return str_contains($message, '5.1.1')
            || str_contains($message, 'user unknown')
            || str_contains($message, 'mailbox not found')
            || str_contains($message, 'no such user');
    }

    private function failureStatus(array $response): string
    {
        $code = (int) ($response['code'] ?? 0);

        return ! empty($response['timed_out']) || ! empty($response['error']) || ($code >= 400 && $code < 500)
            ? 'temporary'
            : 'blocked';
    }
}
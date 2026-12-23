<?php

namespace App\Services\Smtp;

class NativeSmtpConnection implements SmtpConnection
{
    public function __construct(private mixed $stream, private readonly int $readTimeout) {}

    public function writeCommand(string $command): bool
    {
        if (! is_resource($this->stream)) {
            return false;
        }

        return fwrite($this->stream, $command."\r\n") !== false;
    }

    public function readResponse(): array
    {
        if (! is_resource($this->stream)) {
            return ['code' => null, 'message' => '', 'error' => 'socket_closed', 'timed_out' => false];
        }

        stream_set_timeout($this->stream, max(1, $this->readTimeout));
        $lines = [];
        $code = null;
        $timedOut = false;

        for ($lineCount = 0; $lineCount < 20; $lineCount++) {
            $line = fgets($this->stream, 2048);
            if ($line === false) {
                $metadata = stream_get_meta_data($this->stream);
                $timedOut = (bool) ($metadata['timed_out'] ?? false);

                return [
                    'code' => $code,
                    'message' => trim(implode(' ', $lines)),
                    'error' => $timedOut ? 'read_timeout' : 'socket_read_failed',
                    'timed_out' => $timedOut,
                ];
            }

            $line = trim($line);
            $lines[] = $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $match) !== 1) {
                continue;
            }

            $code ??= (int) $match[1];
            if ($match[2] === ' ') {
                return ['code' => $code, 'message' => implode(' ', $lines), 'error' => null, 'timed_out' => false];
            }
        }

        return ['code' => $code, 'message' => implode(' ', $lines), 'error' => 'response_line_limit', 'timed_out' => $timedOut];
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }
}
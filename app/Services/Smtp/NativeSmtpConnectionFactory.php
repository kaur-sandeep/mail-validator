<?php

namespace App\Services\Smtp;

class NativeSmtpConnectionFactory implements SmtpConnectionFactory
{
    public function connect(string $host, int $port, int $connectionTimeout, int $readTimeout): array
    {
        $resolvedIp = $this->publicAddress($host);
        if ($resolvedIp === null) {
            return [
                'connection' => null,
                'error' => ['number' => 0, 'message' => 'MX host did not resolve to a public IP address.'],
                'timed_out' => false,
            ];
        }

        $errno = 0;
        $error = '';
        $context = stream_context_create(['socket' => ['tcp_nodelay' => true]]);
        $address = filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$resolvedIp.']' : $resolvedIp;
        $stream = @stream_socket_client(
            'tcp://'.$address.':'.$port,
            $errno,
            $error,
            max(1, $connectionTimeout),
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($stream === false) {
            return [
                'connection' => null,
                'error' => ['number' => $errno, 'message' => $error],
                'timed_out' => str_contains(strtolower($error), 'timed out'),
            ];
        }

        stream_set_timeout($stream, max(1, $readTimeout));

        return ['connection' => new NativeSmtpConnection($stream, $readTimeout), 'error' => null, 'timed_out' => false, 'resolved_ip' => $resolvedIp];
    }

    private function publicAddress(string $host): ?string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
        if (! filter_var($host, FILTER_VALIDATE_IP)) {
            $ipv6Records = @dns_get_record($host, DNS_AAAA);
            foreach (is_array($ipv6Records) ? $ipv6Records : [] as $record) {
                if (isset($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        foreach (array_unique($addresses) as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                return $address;
            }
        }

        return null;
    }
}
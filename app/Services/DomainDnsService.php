<?php

namespace App\Services;

class DomainDnsService
{
    public function lookup(string $domain): array
    {
        $retries = min(3, max(1, (int) config('verification.dns_retries', 2)));
        $mx = $this->query($domain, DNS_MX, $retries);
        $a = $this->query($domain, DNS_A, $retries);
        $aaaa = defined('DNS_AAAA') ? $this->query($domain, DNS_AAAA, $retries) : [];
        $ns = defined('DNS_NS') ? $this->query($domain, DNS_NS, $retries) : [];
        $checkMx = function_exists('checkdnsrr') && @checkdnsrr($domain, 'MX');
        $checkAddress = function_exists('checkdnsrr') && (@checkdnsrr($domain, 'A') || @checkdnsrr($domain, 'AAAA'));
        $failed = $mx === false || $a === false || $aaaa === false || $ns === false;
        $mxRecords = is_array($mx) ? array_values(array_filter($mx, static fn ($record): bool => isset($record['target']))) : [];
        usort($mxRecords, static fn (array $left, array $right): int => ($left['pri'] ?? 0) <=> ($right['pri'] ?? 0));
        $hasMx = $mxRecords !== [] || $checkMx;
        $hasAddress = (is_array($a) && $a !== []) || (is_array($aaaa) && $aaaa !== []) || $checkAddress;
        $domainExists = $hasMx || $hasAddress || (is_array($ns) && $ns !== []);
        $domainStatus = $domainExists ? 'pass' : ($failed ? 'unknown' : 'fail');
        $addressLookupFailed = $a === false || $aaaa === false;
        $mxStatus = $hasMx
            ? 'pass'
            : (($mx === false || $addressLookupFailed) ? 'unknown' : ($hasAddress ? 'fallback' : 'fail'));

        return [
            'domain_status' => $domainStatus,
            'mx_status' => $mxStatus,
            'mx_records' => $mxRecords,
            'mx_hosts' => array_values(array_unique(array_map(static fn (array $record): string => rtrim(strtolower($record['target']), '.'), $mxRecords))),
            'domain_evidence' => [
                'source' => 'php_dns', 'status' => $domainStatus,
                'response_message' => $domainExists ? 'Domain DNS records found.' : ($failed ? 'DNS lookup failed after retry.' : 'No domain DNS records found.'),
                'error_details' => $failed ? ['retry_count' => $retries, 'lookup_failed' => true] : null,
                'is_conclusive' => ! $failed,
                'metadata' => ['a_records' => is_array($a) ? count($a) : 0, 'aaaa_records' => is_array($aaaa) ? count($aaaa) : 0, 'ns_records' => is_array($ns) ? count($ns) : 0, 'checkdnsrr_found_mx' => $checkMx, 'checkdnsrr_found_address' => $checkAddress],
            ],
            'mx_evidence' => [
                'source' => 'php_dns', 'status' => $mxStatus,
                'response_message' => $hasMx ? 'MX records found by dns_get_record() or checkdnsrr().' : ($mx === false ? 'MX lookup failed after retry.' : 'No MX records found.'),
                'error_details' => $mx === false ? ['retry_count' => $retries, 'lookup_failed' => true] : null,
                'is_conclusive' => $mxStatus !== 'unknown',
                'metadata' => ['mx_hosts' => array_values(array_unique(array_map(static fn (array $record): string => rtrim(strtolower($record['target']), '.'), $mxRecords)))],
            ],
        ];
    }

    private function query(string $domain, int $type, int $retries): array|false
    {
        for ($attempt = 1; $attempt <= $retries; $attempt++) {
            $records = @dns_get_record($domain, $type);
            if (is_array($records)) {
                return $records;
            }

            if ($attempt < $retries) {
                usleep(100_000 * $attempt);
            }
        }

        return false;
    }
}
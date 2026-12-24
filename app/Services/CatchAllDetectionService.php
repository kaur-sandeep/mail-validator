<?php

namespace App\Services;

use Illuminate\Support\Str;

class CatchAllDetectionService
{
    public function __construct(private readonly SmtpProbeService $smtp) {}

    public function check(string $domain, string $targetEmail, array $targetResult, array $mxHosts): array
    {
        if (! config('verification.catch_all_enabled')) {
            return $this->result('unknown', 'Catch-all probing is disabled.', ['catch_all_enabled' => false]);
        }

        if (! in_array($targetResult['status'] ?? 'unknown', ['accepted', 'rejected'], true)) {
            return $this->result('unknown', 'A usable target SMTP result is required before catch-all comparison.', ['target_smtp_status' => $targetResult['status'] ?? 'unknown']);
        }

        $domain = mb_strtolower(rtrim($domain, '.'));

        $randomEmail = Str::lower(Str::random(20)).'@'.$domain;
        if (hash_equals(mb_strtolower($targetEmail), $randomEmail)) {
            $randomEmail = Str::lower(Str::random(24)).'@'.$domain;
        }

        // $randomResult = $this->smtp->verify($randomEmail, $mxHosts);
        // return $this->result('unknown', 'SMTP recipient responses cannot conclusively establish catch-all behavior or normal mailbox status.', [
        //     'target_response_code' => $targetResult['response_code'] ?? null,
        //     'random_response_code' => $randomResult['response_code'] ?? null,
        //     'target_probe_status' => $targetResult['status'] ?? 'unknown',
        //     'random_probe_status' => $randomResult['status'] ?? 'unknown',
        // ]);

       $randomResult = $this->smtp->verify($randomEmail, $mxHosts);

        $randomStatus = $randomResult['status'] ?? 'unknown';
        $metadata = [
            'target_response_code' => $targetResult['response_code'] ?? null,
            'random_response_code' => $randomResult['response_code'] ?? null,
            'target_probe_status' => $targetResult['status'] ?? 'unknown',
            'random_probe_status' => $randomStatus,
        ];

        if ($randomStatus === 'accepted') {
            return $this->result('catch_all', 'The domain accepted a random recipient.', $metadata);
        }

        if ($randomStatus === 'rejected') {
            return $this->result('not_catch_all', 'The domain explicitly rejected a random recipient.', $metadata);
        }

        return $this->result('unknown', 'The random recipient probe was inconclusive.', $metadata);
    
    }

    private function result(string $status, string $message, array $metadata = []): array
    {
        return [
            'status' => $status,
            'source' => 'local_smtp_comparison',
            'verified_at' => now(),
            'response_code' => null,
            'response_message' => $message,
            'error_details' => $status === 'unknown' ? $metadata : null,
            'is_conclusive' => false,
            'metadata' => $metadata,
        ];
    }
}
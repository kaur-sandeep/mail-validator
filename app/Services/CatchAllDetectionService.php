<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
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

        $cacheKey = 'verification:catch-all:'.sha1($domain);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $randomEmail = Str::lower(Str::random(20)).'@'.$domain;
        if (hash_equals(mb_strtolower($targetEmail), $randomEmail)) {
            $randomEmail = Str::lower(Str::random(24)).'@'.$domain;
        }

        $randomResult = $this->smtp->verify($randomEmail, $mxHosts);
        $targetClass = $this->acceptanceClass($targetResult);
        $randomClass = $this->acceptanceClass($randomResult);

        if ($targetClass === 'accepted' && $randomClass === 'accepted') {
            $result = $this->result('catch_all', 'Target and random recipient received the same accepting SMTP class. This indicates likely domain catch-all behavior, not mailbox existence.', [
                'target_response_code' => $targetResult['response_code'] ?? null,
                'random_response_code' => $randomResult['response_code'] ?? null,
                'random_probe_status' => $randomResult['status'],
            ]);
        } elseif (in_array($targetClass, ['accepted', 'rejected'], true)
            && in_array($randomClass, ['accepted', 'rejected'], true)
            && $targetClass !== $randomClass) {
            $result = $this->result('not_catch_all', 'Target and random recipient received different SMTP response classes. Recipient probing remains inconclusive.', [
                'target_response_code' => $targetResult['response_code'] ?? null,
                'random_response_code' => $randomResult['response_code'] ?? null,
                'random_probe_status' => $randomResult['status'],
            ]);
        } elseif ($targetClass === 'rejected' && $randomClass === 'rejected') {
            $result = $this->result('not_catch_all', 'Both target and random recipients were rejected. SMTP policy may still obscure mailbox state.', [
                'target_response_code' => $targetResult['response_code'] ?? null,
                'random_response_code' => $randomResult['response_code'] ?? null,
                'random_probe_status' => $randomResult['status'],
            ]);
        } else {
            $result = $this->result('unknown', 'SMTP responses were blocked, temporary, or otherwise unsuitable for catch-all comparison.', [
                'target_probe_status' => $targetResult['status'] ?? 'unknown',
                'random_probe_status' => $randomResult['status'] ?? 'unknown',
            ]);
        }

        if ($result['status'] !== 'unknown' && ! isset($result['error_details']['retry_after_seconds'])) {
            Cache::put($cacheKey, $result, now()->addMinutes(max(1, (int) config('verification.catch_all_cache_minutes'))));
        }

        return $result;
    }

    private function acceptanceClass(array $result): string
    {
        if (($result['status'] ?? null) === 'accepted') {
            return 'accepted';
        }
        if (($result['status'] ?? null) === 'rejected' && ($result['is_conclusive'] ?? false)) {
            return 'rejected';
        }

        return 'unknown';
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
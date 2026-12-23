<?php

namespace App\Services;

use App\Models\DisposableEmailDomain;
use Illuminate\Support\Facades\Cache;

class DisposableEmailDomainService
{
    public function check(string $domain): array
    {
        $domain = rtrim(mb_strtolower(trim($domain)), '.');
        $datasetUpdatedAt = Cache::remember('verification:disposable-dataset-updated-at', 300, function (): ?string {
            return \App\Models\VerificationDataset::query()
                ->where('dataset_key', 'disposable_email_domains')
                ->value('imported_at');
        });

        if (! $datasetUpdatedAt) {
            return [
                'status' => 'unknown',
                'source' => 'no_dataset_loaded',
                'is_conclusive' => false,
                'response_message' => 'The local disposable-domain dataset has not been imported.',
            ];
        }

        $candidates = [];
        $parts = explode('.', $domain);
        for ($index = 0; $index < count($parts) - 1; $index++) {
            $candidates[] = implode('.', array_slice($parts, $index));
        }

        $matched = Cache::remember(
            'verification:disposable:'.sha1($domain).':'.sha1((string) $datasetUpdatedAt),
            3600,
            fn (): string => DisposableEmailDomain::query()->whereIn('domain', $candidates)->value('domain') ?? '',
        );

        $matched = $matched === '' ? null : $matched;

        return [
            'status' => $matched ? 'detected' : 'not_detected',
            'source' => 'disposable-email-domains CC0 dataset',
            'is_conclusive' => true,
            'response_message' => $matched ? 'Domain matches a locally imported disposable-domain entry.' : 'No domain suffix matched the current local dataset.',
            'metadata' => ['matched_domain' => $matched, 'dataset_updated_at' => $datasetUpdatedAt],
        ];
    }
}
<?php

namespace App\Console\Commands;

use App\Models\DisposableEmailDomain;
use App\Models\VerificationDataset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class UpdateDisposableEmailDataset extends Command
{
    protected $signature = 'mailgauge:datasets:disposable-update {--url=}';

    protected $description = 'Download and import the CC0 disposable email domain dataset';

    public function handle(): int
    {
        $url = (string) ($this->option('url') ?: config('verification.disposable_dataset_url'));
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $this->error('The dataset source must use HTTPS.');

            return self::FAILURE;
        }

        try {
            $response = Http::timeout(30)->withUserAgent('MailGauge self-hosted dataset updater')->get($url)->throw();
            $contents = $response->body();
            if ($contents === '' || strlen($contents) > 5_000_000) {
                throw new \RuntimeException('Dataset is empty or exceeds the 5 MB safety limit.');
            }

            $domains = [];
            foreach (preg_split('/\r\n|\r|\n/', $contents) ?: [] as $line) {
                $domain = rtrim(strtolower(trim($line)), '.');
                if ($domain === '' || str_starts_with($domain, '#') || str_starts_with($domain, '//')) {
                    continue;
                }
                if (strlen($domain) > 253 || filter_var('check@'.$domain, FILTER_VALIDATE_EMAIL) === false) {
                    continue;
                }
                $domains[$domain] = true;
            }

            $domains = array_keys($domains);
            if ($domains === []) {
                throw new \RuntimeException('The dataset contained no valid domains; the current dataset was left unchanged.');
            }
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Dataset update failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $now = now();
        $checksum = hash('sha256', $contents);
        DB::transaction(function () use ($domains, $url, $checksum, $response, $now): void {
            DisposableEmailDomain::query()->where('dataset_key', 'disposable_email_domains')->delete();
            foreach (array_chunk($domains, 1000) as $chunk) {
                $rows = array_map(static fn (string $domain): array => [
                    'domain' => $domain,
                    'dataset_key' => 'disposable_email_domains',
                    'dataset_updated_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);
                DisposableEmailDomain::query()->insertOrIgnore($rows);
            }

            VerificationDataset::query()->updateOrCreate(
                ['dataset_key' => 'disposable_email_domains'],
                [
                    'source_url' => $url,
                    'license' => 'CC0-1.0',
                    'checksum' => $checksum,
                    'record_count' => count($domains),
                    'updated_at_source' => $this->parseLastModified($response->header('Last-Modified')),
                    'imported_at' => $now,
                    'details' => ['repository' => 'disposable-email-domains/disposable-email-domains', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
                ],
            );
        });

        $path = config('verification.disposable_dataset_location');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, implode("\n", $domains)."\n");
        Cache::forget('verification:disposable-dataset-updated-at');

        $this->info('Imported '.number_format(count($domains)).' disposable domains under CC0-1.0.');

        return self::SUCCESS;
    }

    private function parseLastModified(?string $value): mixed
    {
        if (! $value) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
<?php

namespace App\Console\Commands;

use App\Models\VerificationDataset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ImportReputationDataset extends Command
{
    protected $signature = 'mailgauge:reputation:import {path?} {--source=} {--license=} {--dataset=local-spam-traps}';

    protected $description = 'Import an exact-address reputation list with explicit source and license provenance';

    public function handle(): int
    {
        $path = $this->argument('path') ?: rtrim(config('verification.suppression_list_location'), '/\\').DIRECTORY_SEPARATOR.'reputation-addresses.txt';
        $source = trim((string) $this->option('source'));
        $license = trim((string) $this->option('license'));
        $datasetKey = trim((string) $this->option('dataset'));
        if (! File::isFile($path) || $source === '' || $license === '' || $datasetKey === '') {
            $this->error('Provide an existing file and non-empty --source, --license, and --dataset values.');

            return self::FAILURE;
        }

        $contents = File::get($path);
        if (strlen($contents) > 20_000_000) {
            $this->error('Import files are limited to 20 MB.');

            return self::FAILURE;
        }

        $emails = [];
        foreach (preg_split('/\r\n|\r|\n/', $contents) ?: [] as $line) {
            $email = strtolower(trim($line));
            if ($email === '' || str_starts_with($email, '#') || str_starts_with($email, '//')) {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[$email] = true;
            }
        }

        $emails = array_keys($emails);
        if ($emails === []) {
            $this->error('No valid email addresses were found; existing data was left unchanged.');

            return self::FAILURE;
        }

        $now = now();
        DB::transaction(function () use ($emails, $source, $license, $datasetKey, $contents, $now): void {
            DB::table('suppression_entries')->whereNull('user_id')->where('dataset_key', $datasetKey)->delete();
            foreach (array_chunk($emails, 500) as $chunk) {
                $rows = [];
                foreach ($chunk as $email) {
                    $emailHash = hash('sha256', $email);
                    $rows[] = [
                        'user_id' => null,
                        'normalized_email' => null,
                        'email_hash' => $emailHash,
                        'reason' => 'spam_trap',
                        'source' => $source,
                        'license' => $license,
                        'dataset_key' => $datasetKey,
                        'entry_key' => hash('sha256', 'global|'.$emailHash.'|spam_trap|'.$datasetKey),
                        'suppressed_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('suppression_entries')->insertOrIgnore($rows);
            }

            VerificationDataset::query()->updateOrCreate(
                ['dataset_key' => $datasetKey],
                [
                    'source_url' => $source,
                    'license' => $license,
                    'checksum' => hash('sha256', $contents),
                    'record_count' => count($emails),
                    'imported_at' => $now,
                    'details' => ['format' => 'one normalized email address per line', 'match_type' => 'exact address'],
                ],
            );
        });

        $this->info('Imported '.number_format(count($emails)).' addresses from '.$source.' ('.$license.').');

        return self::SUCCESS;
    }
}
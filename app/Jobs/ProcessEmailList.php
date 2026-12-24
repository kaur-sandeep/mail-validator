<?php

namespace App\Jobs;

use App\Imports\CountListRowsImport;
use App\Imports\ListRowsImport;
use App\Models\EmailList;
use App\Models\VerificationJob as VerificationJobRecord;
use App\Services\EmailListRowProcessor;
use App\Services\EmailListInsightService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use SplFileObject;
use Throwable;

class ProcessEmailList implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 3600;

    public function __construct(
        public readonly int $emailListId,
        public readonly int $verificationJobId,
    ) {}

    public function handle(EmailListRowProcessor $processor, EmailListInsightService $insights): void
    {
        $list = EmailList::query()->findOrFail($this->emailListId);
        $jobRecord = VerificationJobRecord::query()->findOrFail($this->verificationJobId);

        if (in_array($list->status, ['stopping', 'cancelled'], true)) {
            $list->update(['status' => 'cancelled']);
            $jobRecord->update(['status' => 'cancelled', 'finished_at' => now()]);

            return;
        }

        if ($list->status === 'queued') {
            $started = EmailList::query()
                ->whereKey($list->id)
                ->where('status', 'queued')
                ->update(['status' => 'processing']);
            $list->refresh();

            if (! $started) {
                if (in_array($list->status, ['stopping', 'cancelled'], true)) {
                    $list->update(['status' => 'cancelled']);
                    $jobRecord->update(['status' => 'cancelled', 'finished_at' => now()]);
                }

                return;
            }
        } elseif ($list->status !== 'processing') {
            return;
        }

        $path = Storage::disk('local')->path($list->file_path);

        $jobRecord->update([
            'status' => 'processing',
            'attempts' => $jobRecord->attempts + 1,
            'started_at' => now(),
            'failure_reason' => null,
        ]);

        if ($list->file_type === 'txt') {
            $totalRows = $this->countTextRows($path);
            $list->update(['total_rows' => $totalRows]);
            $jobRecord->update(['last_row_number' => max($jobRecord->first_row_number, $totalRows)]);
            $this->processTextFile($path, $list, $processor);
        } else {
            $counter = new CountListRowsImport();
            Excel::import($counter, $list->file_path, 'local');
            $list->update(['total_rows' => $counter->count]);
            $jobRecord->update(['last_row_number' => max($jobRecord->first_row_number, $counter->count + 1)]);
            Excel::import(new ListRowsImport($list, $processor), $list->file_path, 'local');
        }

        if ($list->fresh()->status === 'stopping') {
            $list->update(['status' => 'cancelled']);
            $jobRecord->update(['status' => 'cancelled', 'finished_at' => now()]);
            $insights->recompute($list->fresh());

            return;
        }

        $list->update(['status' => 'completed', 'completed_at' => now()]);
        $jobRecord->update(['status' => 'completed', 'finished_at' => now()]);
        $insights->recompute($list->fresh());
    }

    public function failed(?Throwable $exception): void
    {
        EmailList::query()->whereKey($this->emailListId)->update(['status' => 'failed']);
        VerificationJobRecord::query()->whereKey($this->verificationJobId)->update([
            'status' => 'failed',
            'failure_reason' => mb_substr($exception?->getMessage() ?? 'Unknown queue failure', 0, 5000),
            'finished_at' => now(),
        ]);
    }

    private function processTextFile(string $path, EmailList $list, EmailListRowProcessor $processor): void
    {
        $file = new SplFileObject($path, 'r');
        $rowNumber = 0;

        while (! $file->eof()) {
            $line = $file->fgets();
            if ($line === false) {
                break;
            }

            $rowNumber++;
            $processor->process($list, $rowNumber, [rtrim($line, "\r\n")]);
        }

        $list->update(['total_rows' => $rowNumber]);
    }

    private function countTextRows(string $path): int
    {
        $file = new SplFileObject($path, 'r');
        $count = 0;

        while (! $file->eof()) {
            if ($file->fgets() === false) {
                break;
            }
            $count++;
        }

        return $count;
    }
}
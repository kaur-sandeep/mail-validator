<?php

namespace App\Jobs;

use App\Models\EmailList;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReverifyEmailList implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(
        public readonly int $emailListId,
        public readonly string $runUuid,
    ) {}

    public function handle(): void
    {
        $batch = $this->batch();
        if (! $batch) {
            return;
        }

        EmailList::query()->findOrFail($this->emailListId)
            ->verifications()
            ->where('email', '<>', '')
            ->orderBy('id')
            ->chunkById(250, function ($verifications) use ($batch): void {
                $jobs = $verifications->map(
                    fn ($verification): ReverifyEmailVerification => new ReverifyEmailVerification($verification->id, $this->runUuid),
                )->all();
                $batch->add($jobs);
            });
    }
}
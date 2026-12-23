<?php

namespace App\Jobs;

use App\Models\EmailVerification;
use App\Models\VerificationLog;
use App\Services\EmailVerificationService;
use App\Services\VerificationEvidenceWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReverifyEmailVerification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(
        public readonly int $verificationId,
        public readonly string $runUuid,
    ) {}

    public function handle(EmailVerificationService $verifier, VerificationEvidenceWriter $evidenceWriter): void
    {
        $verification = EmailVerification::query()->with('user')->findOrFail($this->verificationId);
        $result = $verifier->verify($verification->email, $verification->user);
        $evidence = $result['evidence'] ?? [];
        unset($result['evidence']);

        DB::transaction(function () use ($verification, $result, $evidence, $evidenceWriter): void {
            $verification->update($result);
            $evidenceWriter->record($verification, $evidence, $this->runUuid);
            VerificationLog::query()->create([
                'email_verification_id' => $verification->id,
                'user_id' => $verification->user_id,
                'stage' => 'list_reverification',
                'outcome' => $result['status'],
                'details' => [
                    'run_uuid' => $this->runUuid,
                    'mailbox_confidence' => $result['mailbox_confidence'] ?? 'unconfirmed',
                ],
            ]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $verification = EmailVerification::query()->find($this->verificationId);
        if (! $verification) {
            return;
        }

        VerificationLog::query()->create([
            'email_verification_id' => $verification->id,
            'user_id' => $verification->user_id,
            'stage' => 'list_reverification',
            'outcome' => 'failed',
            'details' => [
                'run_uuid' => $this->runUuid,
                'error' => mb_substr($exception?->getMessage() ?? 'Re-verification failed.', 0, 500),
            ],
        ]);
    }
}
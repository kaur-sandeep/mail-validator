<?php

namespace App\Jobs;

use App\Models\EmailVerification;
use App\Models\VerificationEvidence;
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

class EnrichEmailVerification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public array $backoff = [5, 20];

    public function __construct(public readonly int $verificationId) {}

    public function handle(EmailVerificationService $verifier, VerificationEvidenceWriter $evidenceWriter): void
    {
        $verification = EmailVerification::query()->findOrFail($this->verificationId);
        if ($verification->smtp_status !== 'not_checked' && $verification->smtp_status !== 'temporary') {
            return;
        }

        $layers = $verifier->verifyQueuedNetworkLayers($verification);
        $signals = $verification->only([
            'syntax_status', 'domain_status', 'mx_status', 'spam_trap_status',
            'suppression_status', 'disposable_status', 'role_status', 'catch_all_status',
        ]);
        $signals['syntax_evidence'] = $verification->evidence()->where('layer', 'syntax')->latest('id')->first()?->only([
            'status', 'is_conclusive',
        ]);
        $signals['smtp_status'] = $layers['smtp']['status'];
        $signals['domain_status'] = $layers['domain_status'];
        $signals['mx_status'] = $layers['mx_status'];
        $signals['domain_evidence'] = $layers['domain_evidence'];
        $signals['mx_evidence'] = $layers['mx_evidence'];
        $signals['catch_all_status'] = $layers['catch_all']['status'];
        $signals['smtp_evidence'] = $layers['smtp'];
        $signals['catch_all_evidence'] = $layers['catch_all'];
        $classification = $verifier->classify($signals);

        DB::transaction(function () use ($verification, $layers, $classification, $evidenceWriter): void {
            $verification->update([
                'domain_status' => $layers['domain_status'],
                'mx_status' => $layers['mx_status'],
                'smtp_status' => $layers['smtp']['status'],
                'mailbox_confidence' => $classification['mailbox_confidence'] ?? 'unconfirmed',
                'catch_all_status' => $layers['catch_all']['status'],
                'status' => $classification['status'],
                'remarks' => $classification['remarks'],
            ]);
            $evidenceWriter->record($verification, [
                'domain' => $layers['domain_evidence'],
                'mx' => $layers['mx_evidence'],
                'smtp' => $layers['smtp'],
                'catch_all' => $layers['catch_all'],
            ]);
            VerificationLog::query()->create([
                'email_verification_id' => $verification->id,
                'user_id' => $verification->user_id,
                'stage' => 'smtp_enrichment',
                'outcome' => $layers['smtp']['status'],
                'details' => [
                    'catch_all_status' => $layers['catch_all']['status'],
                    'response_code' => $layers['smtp']['response_code'] ?? null,
                    'is_conclusive' => $layers['smtp']['is_conclusive'] ?? false,
                ],
            ]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $verification = EmailVerification::query()->find($this->verificationId);
        if ($verification) {
            if (in_array($verification->smtp_status, ['not_checked', 'temporary'], true)) {
                $verification->update([
                    'domain_status' => $verification->domain_status === 'not_checked' ? 'unknown' : $verification->domain_status,
                    'mx_status' => $verification->mx_status === 'not_checked' ? 'unknown' : $verification->mx_status,
                    'smtp_status' => 'unknown',
                    'mailbox_confidence' => 'unconfirmed',
                    'catch_all_status' => 'unknown',
                ]);
            }
            foreach (['domain', 'mx', 'smtp', 'catch_all'] as $layer) {
                VerificationEvidence::query()->updateOrCreate(
                    ['email_verification_id' => $verification->id, 'layer' => $layer],
                    [
                        'source' => 'queue_worker',
                        'status' => 'unknown',
                        'response_code' => null,
                        'response_message' => 'Network enrichment did not complete; no mailbox conclusion was made.',
                        'verified_at' => now(),
                        'error_details' => ['exception' => $exception ? class_basename($exception) : 'Unknown', 'message' => mb_substr($exception?->getMessage() ?? 'Queue enrichment failed.', 0, 500)],
                        'is_conclusive' => false,
                        'metadata' => null,
                    ],
                );
            }
        }

        VerificationLog::query()->create([
            'email_verification_id' => $this->verificationId,
            'user_id' => $verification?->user_id,
            'stage' => 'smtp_enrichment',
            'outcome' => 'failed',
            'details' => ['error' => mb_substr($exception?->getMessage() ?? 'Queue enrichment failed.', 0, 500)],
        ]);
    }
}
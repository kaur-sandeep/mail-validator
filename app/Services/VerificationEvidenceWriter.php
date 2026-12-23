<?php

namespace App\Services;

use App\Models\EmailVerification;
use App\Models\VerificationEvidence;
use Illuminate\Support\Str;

class VerificationEvidenceWriter
{
    public function record(EmailVerification $verification, array $evidence, ?string $runUuid = null): void
    {
        $runUuid ??= (string) Str::uuid();

        foreach ($evidence as $layer => $item) {
            VerificationEvidence::query()->create([
                    'email_verification_id' => $verification->id,
                    'layer' => $layer,
                    'run_uuid' => $runUuid,
                    'source' => $item['source'] ?? 'local',
                    'status' => $item['status'] ?? 'unknown',
                    'response_code' => $item['response_code'] ?? null,
                    'response_message' => $item['response_message'] ?? null,
                    'verified_at' => $item['verified_at'] ?? now(),
                    'error_details' => $item['error_details'] ?? null,
                    'is_conclusive' => (bool) ($item['is_conclusive'] ?? false),
                    'metadata' => $item['metadata'] ?? null,
                ]);
        }
    }
}
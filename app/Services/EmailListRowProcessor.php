<?php

namespace App\Services;

use App\Exceptions\InsufficientCreditsException;
use App\Models\EmailList;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EmailListRowProcessor
{
    public function __construct(
        private readonly EmailVerificationService $verifier,
        private readonly CreditLedgerService $credits,
        private readonly VerificationEvidenceWriter $evidenceWriter,
    ) {}

    public function process(EmailList $list, int $rowNumber, array $values): void
    {
        if ($list->fresh()->status !== 'processing') {
            return;
        }

        if ($list->verifications()->where('source_row_number', $rowNumber)->exists()) {
            return;
        }

        $values = array_values($values);
        $email = mb_strtolower(trim((string) ($values[$list->email_column_index] ?? '')));
        $duplicateCandidate = $email === '' ? null : $list->verifications()
            ->where('email', $email)
            ->where('source_row_number', '<', $rowNumber)
            ->orderBy('source_row_number')
            ->with('evidence')
            ->first();
        $sourceData = array_map(static function ($value) {
            return is_scalar($value) || $value === null ? $value : json_encode($value);
        }, $values);
        $result = $email === ''
            ? [
                'email' => '', 'syntax_status' => 'not_checked', 'domain_status' => 'not_checked',
                'mx_status' => 'not_checked', 'smtp_status' => 'not_checked',
                'spam_trap_status' => 'unknown', 'disposable_status' => 'unknown',
                'role_status' => 'unknown', 'catch_all_status' => 'unknown',
                'status' => EmailVerification::STATUS_UNKNOWN,
                'remarks' => 'No email value was present in this source row.',
                'evidence' => [
                    'syntax' => ['source' => 'uploaded_row', 'status' => 'not_checked', 'response_message' => 'No email value was present.', 'is_conclusive' => true],
                    'domain' => ['source' => 'uploaded_row', 'status' => 'not_checked', 'response_message' => 'No email value was present.', 'is_conclusive' => true],
                    'mx' => ['source' => 'uploaded_row', 'status' => 'not_checked', 'response_message' => 'No email value was present.', 'is_conclusive' => true],
                ],
            ]
            : ($duplicateCandidate
                ? $this->duplicateResult($email, $duplicateCandidate)
                : $this->verifier->verify($email, User::query()->findOrFail($list->user_id)));

        DB::transaction(function () use ($list, $rowNumber, $email, $sourceData, $result): void {
            if ($list->verifications()->where('source_row_number', $rowNumber)->exists()) {
                return;
            }

            $duplicate = $email === '' ? null : $list->verifications()
                ->where('email', $email)
                ->where('source_row_number', '<', $rowNumber)
                ->orderBy('source_row_number')
                ->first();

            if ($duplicate) {
                $result = array_merge($result, [
                    'syntax_status' => $duplicate->syntax_status,
                    'domain_status' => $duplicate->domain_status,
                    'mx_status' => $duplicate->mx_status,
                    'smtp_status' => $duplicate->smtp_status,
                    'spam_trap_status' => $duplicate->spam_trap_status,
                    'disposable_status' => $duplicate->disposable_status,
                    'role_status' => $duplicate->role_status,
                    'catch_all_status' => $duplicate->catch_all_status,
                    'status' => $duplicate->status,
                    'remarks' => 'Duplicate of source row '.$duplicate->source_row_number.'. '.$duplicate->remarks,
                ]);
                $list->increment('duplicate_rows');
            } elseif ($email !== '') {
                $account = User::query()->findOrFail($list->user_id);

                if ($account->credits < 1 && ! $account->hasUnlimitedVerifications()) {
                    $result = array_merge($result, [
                        'syntax_status' => 'not_checked', 'domain_status' => 'not_checked',
                        'mx_status' => 'not_checked', 'smtp_status' => 'not_checked',
                        'status' => EmailVerification::STATUS_UNKNOWN,
                        'remarks' => 'Not checked because the account has no remaining credits.',
                    ]);
                }
            }

            $evidence = $result['evidence'] ?? [];
            unset($result['evidence']);
            $verification = $list->verifications()->create(array_merge($result, [
                'user_id' => $list->user_id,
                'source_row_number' => $rowNumber,
                'source_data' => $sourceData,
            ]));
            $this->evidenceWriter->record($verification, $evidence);

            if ($email !== '' && ! $duplicate && $verification->remarks !== 'Not checked because the account has no remaining credits.') {
                try {
                    $this->credits->chargeVerification(
                        User::query()->findOrFail($list->user_id),
                        $verification,
                        'list:'.$list->id.':row:'.$rowNumber,
                    );
                } catch (InsufficientCreditsException) {
                    $verification->update([
                        'syntax_status' => 'not_checked', 'domain_status' => 'not_checked',
                        'mx_status' => 'not_checked', 'smtp_status' => 'not_checked',
                        'status' => EmailVerification::STATUS_UNKNOWN,
                        'remarks' => 'Not checked because the account has no remaining credits.',
                    ]);
                }
            }

            $list->increment('processed_rows');
        });
    }

    private function duplicateResult(string $email, EmailVerification $duplicate): array
    {
        $evidence = [];
        foreach ($duplicate->evidence as $entry) {
            $evidence[$entry->layer] = [
                'source' => $entry->source,
                'status' => $entry->status,
                'response_code' => $entry->response_code,
                'response_message' => $entry->response_message,
                'verified_at' => $entry->verified_at,
                'error_details' => $entry->error_details,
                'is_conclusive' => $entry->is_conclusive,
                'metadata' => $entry->metadata,
            ];
        }

        return array_merge($duplicate->only([
            'syntax_status', 'domain_status', 'mx_status', 'smtp_status', 'spam_trap_status',
            'suppression_status', 'disposable_status', 'role_status', 'catch_all_status', 'status',
        ]), [
            'email' => $email,
            'remarks' => 'Duplicate of source row '.$duplicate->source_row_number.'. '.$duplicate->remarks,
            'evidence' => $evidence,
        ]);
    }
}
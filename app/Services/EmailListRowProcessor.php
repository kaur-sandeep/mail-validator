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
    ) {}

    public function process(EmailList $list, int $rowNumber, array $values): void
    {
        if ($list->verifications()->where('source_row_number', $rowNumber)->exists()) {
            return;
        }

        $values = array_values($values);
        $email = mb_strtolower(trim((string) ($values[$list->email_column_index] ?? '')));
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
            ]
            : $this->verifier->verify($email);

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
                $userBalance = User::query()->whereKey($list->user_id)->value('credits');

                if ($userBalance < 1) {
                    $result = array_merge($result, [
                        'syntax_status' => 'not_checked', 'domain_status' => 'not_checked',
                        'mx_status' => 'not_checked', 'smtp_status' => 'not_checked',
                        'status' => EmailVerification::STATUS_UNKNOWN,
                        'remarks' => 'Not checked because the account has no remaining credits.',
                    ]);
                }
            }

            $verification = $list->verifications()->create(array_merge($result, [
                'user_id' => $list->user_id,
                'source_row_number' => $rowNumber,
                'source_data' => $sourceData,
            ]));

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
}
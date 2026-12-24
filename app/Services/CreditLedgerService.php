<?php

namespace App\Services;

use App\Exceptions\InsufficientCreditsException;
use App\Models\CreditTransaction;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreditLedgerService
{
    public function chargeVerification(User $user, EmailVerification $verification, string $idempotencyKey): CreditTransaction
    {
        return DB::transaction(function () use ($user, $verification, $idempotencyKey): CreditTransaction {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = CreditTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            if ($lockedUser->hasUnlimitedVerifications()) {
                return $lockedUser->creditTransactions()->create([
                    'email_verification_id' => $verification->id,
                    'idempotency_key' => $idempotencyKey,
                    'amount' => 0,
                    'balance_after' => $lockedUser->credits,
                    'reason' => 'admin_unlimited_verification',
                ]);
            }

            if ($lockedUser->credits < 1) {
                throw new InsufficientCreditsException('You do not have enough verification credits.');
            }

            $lockedUser->decrement('credits');
            $lockedUser->refresh();

            return $lockedUser->creditTransactions()->create([
                'email_verification_id' => $verification->id,
                'idempotency_key' => $idempotencyKey,
                'amount' => -1,
                'balance_after' => $lockedUser->credits,
                'reason' => 'single_email_verification',
            ]);
        });
    }
}
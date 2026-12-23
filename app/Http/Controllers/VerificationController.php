<?php

namespace App\Http\Controllers;

use App\Models\CreditTransaction;
use App\Models\EmailVerification;
use App\Models\VerificationLog;
use App\Jobs\EnrichEmailVerification;
use App\Services\CreditLedgerService;
use App\Services\EmailVerificationService;
use App\Services\VerificationEvidenceWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class VerificationController extends Controller
{
    public function create(): View
    {
        return view('verify.single', ['idempotencyKey' => (string) Str::uuid()]);
    }

    public function store(Request $request, EmailVerificationService $verifier, CreditLedgerService $credits, VerificationEvidenceWriter $evidenceWriter): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:320'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $user = $request->user();
        $idempotencyKey = 'single:'.$user->id.':'.$data['idempotency_key'];
        $existing = CreditTransaction::query()
            ->where('idempotency_key', $idempotencyKey)
            ->where('user_id', $user->id)
            ->with('verification')
            ->first();

        if ($existing?->verification) {
            return redirect()->route('verifications.show', $existing->verification);
        }

        $result = $verifier->verify($data['email'], $user, false, true);
        $evidence = $result['evidence'] ?? [];
        unset($result['evidence']);

        try {
            $verification = DB::transaction(function () use ($user, $result, $evidence, $idempotencyKey, $credits, $evidenceWriter): EmailVerification {
                $lockedUser = \App\Models\User::query()->lockForUpdate()->findOrFail($user->id);
                $existing = CreditTransaction::query()
                    ->where('user_id', $lockedUser->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->with('verification')
                    ->first();

                if ($existing?->verification) {
                    return $existing->verification;
                }

                $verification = $lockedUser->verifications()->create($result);
                $credits->chargeVerification($lockedUser, $verification, $idempotencyKey);
                $evidenceWriter->record($verification, $evidence);

                VerificationLog::query()->create([
                    'email_verification_id' => $verification->id,
                    'user_id' => $user->id,
                    'stage' => 'verification_completed',
                    'outcome' => $result['status'],
                    'details' => collect($result)->except(['email', 'remarks'])->all(),
                ]);

                return $verification;
            });
        } catch (RuntimeException $exception) {
            return back()->withErrors(['email' => $exception->getMessage()])->withInput($request->except('idempotency_key'));
        }

        if ($verification->syntax_status === 'pass') {
            EnrichEmailVerification::dispatch($verification->id)->afterCommit();
        }

        return redirect()->route('verifications.show', $verification);
    }

    public function show(Request $request, EmailVerification $verification): View
    {
        abort_unless($verification->user_id === $request->user()->id || $request->user()->is_admin, 404);

        return view('verify.result', ['verification' => $verification->load('evidence')]);
    }

    public function progress(Request $request, EmailVerification $verification): \Illuminate\Http\JsonResponse
    {
        abort_unless($verification->user_id === $request->user()->id || $request->user()->is_admin, 404);

        return response()->json([
            'status' => $verification->status,
            'smtp_status' => $verification->smtp_status,
            'mailbox_confidence' => $verification->mailbox_confidence,
            'catch_all_status' => $verification->catch_all_status,
            'pending' => $verification->domain_status === 'not_checked'
                || $verification->mx_status === 'not_checked'
                || ($verification->smtp_status === 'not_checked' && config('verification.smtp_enabled')),
        ]);
    }
}
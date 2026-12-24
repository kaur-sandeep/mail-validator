<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessEmailList;
use App\Jobs\EnrichEmailVerification;
use App\Models\ApiKey;
use App\Models\ApiUsageLog;
use App\Models\EmailList;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\VerificationJob;
use App\Services\CreditLedgerService;
use App\Services\EmailVerificationService;
use App\Services\VerificationEvidenceWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApiVerificationController extends Controller
{
    public function single(Request $request, EmailVerificationService $verifier, CreditLedgerService $credits, VerificationEvidenceWriter $evidenceWriter): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:320']]);
        $key = $this->apiKey($request);
        $idempotencyKey = $this->idempotencyKey($request);
        $existing = ApiUsageLog::query()->where('api_key_id', $key->id)->where('idempotency_key', $idempotencyKey)->first();

        if ($existing?->response_id) {
            $verification = EmailVerification::query()->where('user_id', $key->user_id)->findOrFail($existing->response_id);

            return response()->json([
                'data' => $verification->load('evidence'),
                'remaining_credits' => $key->user->credits,
                'unlimited_verifications' => $key->user->hasUnlimitedVerifications(),
            ]);
        }
        if ($existing) {
            return response()->json(['message' => 'Insufficient verification credits.'], 402);
        }

        $result = $verifier->verify($data['email'], $key->user, false, true);
        $evidence = $result['evidence'] ?? [];
        unset($result['evidence']);
        $verification = DB::transaction(function () use ($key, $idempotencyKey, $result, $evidence, $credits, $evidenceWriter): ?EmailVerification {
            $user = User::query()->lockForUpdate()->findOrFail($key->user_id);
            $existing = ApiUsageLog::query()->where('api_key_id', $key->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing->response_id
                    ? EmailVerification::query()->findOrFail($existing->response_id)
                    : null;
            }

            if ($user->credits < 1 && ! $user->hasUnlimitedVerifications()) {
                ApiUsageLog::query()->create([
                    'api_key_id' => $key->id, 'user_id' => $user->id,
                    'idempotency_key' => $idempotencyKey, 'endpoint' => '/api/v1/verifications',
                    'http_method' => 'POST', 'status_code' => 402,
                ]);

                return null;
            }

            $verification = $user->verifications()->create($result);
            $credits->chargeVerification($user, $verification, 'api:'.$key->id.':'.$idempotencyKey);
            $evidenceWriter->record($verification, $evidence);
            ApiUsageLog::query()->create([
                'api_key_id' => $key->id, 'user_id' => $user->id,
                'idempotency_key' => $idempotencyKey, 'endpoint' => '/api/v1/verifications',
                'http_method' => 'POST', 'status_code' => 200, 'response_id' => $verification->id,
            ]);

            return $verification;
        });

        if (! $verification) {
            return response()->json(['message' => 'Insufficient verification credits.'], 402);
        }

        if ($verification->syntax_status === 'pass') {
            EnrichEmailVerification::dispatch($verification->id)->afterCommit();
        }

        $account = User::query()->findOrFail($key->user_id);

        return response()->json([
            'data' => $verification->load('evidence'),
            'remaining_credits' => $account->credits,
            'unlimited_verifications' => $account->hasUnlimitedVerifications(),
        ]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'emails' => ['required', 'array', 'min:1', 'max:500'],
            'emails.*' => ['required', 'string', 'max:320'],
        ]);
        $key = $this->apiKey($request);
        $idempotencyKey = $this->idempotencyKey($request);
        $existing = ApiUsageLog::query()->where('api_key_id', $key->id)->where('idempotency_key', $idempotencyKey)->first();

        if ($existing?->response_id) {
            return response()->json([
                'list_id' => $existing->response_id,
                'status' => 'queued',
                'unlimited_verifications' => $key->user->hasUnlimitedVerifications(),
            ], 202);
        }

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['Email']);
        foreach ($data['emails'] as $email) {
            fputcsv($stream, [$email]);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $path = 'email-lists/api-'.Str::uuid().'.csv';
        Storage::disk('local')->put($path, $csv);

        try {
            [$list, $verificationJob] = DB::transaction(function () use ($key, $idempotencyKey, $data, $path): array {
                $user = User::query()->lockForUpdate()->findOrFail($key->user_id);
                $existing = ApiUsageLog::query()->where('api_key_id', $key->id)->where('idempotency_key', $idempotencyKey)->first();
                if ($existing?->response_id) {
                    return [EmailList::query()->findOrFail($existing->response_id), null];
                }

                $list = $user->emailLists()->create([
                    'name' => 'API bulk '.now()->format('Y-m-d H:i'),
                    'original_filename' => 'api-bulk.csv', 'file_path' => $path,
                    'file_type' => 'csv', 'original_columns' => ['Email'],
                    'email_column_index' => 0, 'status' => 'queued',
                    'total_rows' => count($data['emails']),
                ]);
                $verificationJob = VerificationJob::query()->create([
                    'email_list_id' => $list->id, 'batch_uuid' => (string) Str::uuid(),
                    'first_row_number' => 2, 'last_row_number' => count($data['emails']) + 1,
                    'status' => 'queued',
                ]);
                ApiUsageLog::query()->create([
                    'api_key_id' => $key->id, 'user_id' => $user->id,
                    'idempotency_key' => $idempotencyKey, 'endpoint' => '/api/v1/verifications/bulk',
                    'http_method' => 'POST', 'status_code' => 202, 'request_count' => count($data['emails']),
                    'response_id' => $list->id,
                ]);

                return [$list, $verificationJob];
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($verificationJob) {
            ProcessEmailList::dispatch($list->id, $verificationJob->id)->afterCommit();
        }

        return response()->json([
            'list_id' => $list->id,
            'status' => $verificationJob ? 'queued' : 'already_queued',
            'unlimited_verifications' => $key->user->hasUnlimitedVerifications(),
        ], 202);
    }

    public function bulkStatus(Request $request, EmailList $emailList): JsonResponse
    {
        abort_unless($emailList->user_id === $this->apiKey($request)->user_id, 404);

        return response()->json([
            'list_id' => $emailList->id,
            'status' => $emailList->status,
            'total_rows' => $emailList->total_rows,
            'processed_rows' => $emailList->processed_rows,
            'duplicate_rows' => $emailList->duplicate_rows,
            'completed_at' => $emailList->completed_at,
        ]);
    }

    public function bulkResults(Request $request, EmailList $emailList): JsonResponse
    {
        abort_unless($emailList->user_id === $this->apiKey($request)->user_id, 404);
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return response()->json($emailList->verifications()
            ->with('evidence')
            ->orderBy('source_row_number')
            ->paginate($data['per_page'] ?? 50));
    }

    private function apiKey(Request $request): ApiKey
    {
        return $request->attributes->get('apiKey');
    }

    private function idempotencyKey(Request $request): string
    {
        $value = $request->header('Idempotency-Key');
        if (! is_string($value) || ! Str::isUuid($value)) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Provide a UUID Idempotency-Key header.']);
        }

        return $value;
    }
}
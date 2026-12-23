<?php

namespace App\Services;

use App\Models\SuppressionEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SuppressionListService
{
    public function check(string $email, ?User $user): array
    {
        $normalized = mb_strtolower(trim($email));
        $hash = hash('sha256', $normalized);
        $query = SuppressionEntry::query()
            ->where('email_hash', $hash)
            ->where(function ($query) use ($user): void {
                $query->whereNull('user_id');
                if ($user) {
                    $query->orWhere('user_id', $user->id);
                }
            })
            ->orderByRaw("CASE reason WHEN 'complaint' THEN 0 WHEN 'unsubscribe' THEN 1 WHEN 'spam_trap' THEN 2 ELSE 3 END");
        $entry = $query->first();
        $trap = (clone $query)->where('reason', SuppressionEntry::REASON_SPAM_TRAP)->first();

        return [
            'suppression_status' => $entry ? 'suppressed' : 'not_suppressed',
            'spam_trap_status' => $trap ? 'detected' : 'unknown',
            'entry' => $entry,
            'suppression_evidence' => [
                'source' => $entry?->source ?? 'user_and_local_suppression_lists',
                'status' => $entry ? 'suppressed' : 'not_suppressed',
                'response_message' => $entry ? 'Address matched a suppression entry ('.$entry->reason.').' : 'No matching user or global suppression entry was found.',
                'is_conclusive' => true,
                'metadata' => $entry ? ['reason' => $entry->reason, 'dataset_key' => $entry->dataset_key] : null,
            ],
            'spam_trap_evidence' => [
                'source' => $trap?->source ?? 'local_reputation_datasets',
                'status' => $trap ? 'detected' : 'unknown',
                'response_message' => $trap ? 'Exact address matched a locally imported spam-trap record.' : 'No authoritative trap match is available; absence from local lists is not proof that the address is not a trap.',
                'is_conclusive' => $trap !== null,
                'metadata' => $trap ? ['license' => $trap->license, 'dataset_key' => $trap->dataset_key] : null,
            ],
        ];
    }

    public function add(string $email, string $reason, ?User $user, string $source = 'user', ?string $license = null, ?string $datasetKey = null): SuppressionEntry
    {
        $normalized = mb_strtolower(trim($email));
        $hash = hash('sha256', $normalized);
        $scope = $user?->id ?? 'global';
        $entryKey = hash('sha256', $scope.'|'.$hash.'|'.$reason.'|'.($datasetKey ?? ''));

        return DB::transaction(function () use ($user, $normalized, $hash, $reason, $source, $license, $datasetKey, $entryKey): SuppressionEntry {
            return SuppressionEntry::query()->updateOrCreate(
                ['entry_key' => $entryKey],
                [
                    'user_id' => $user?->id,
                    'normalized_email' => $normalized,
                    'email_hash' => $hash,
                    'reason' => $reason,
                    'source' => $source,
                    'license' => $license,
                    'dataset_key' => $datasetKey,
                    'suppressed_at' => now(),
                ],
            );
        });
    }
}
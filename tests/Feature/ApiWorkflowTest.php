<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\ApiUsageLog;
use App\Models\CreditTransaction;
use App\Models\EmailList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_api_verification_is_idempotent_and_charges_once(): void
    {
        $user = User::factory()->create(['credits' => 3]);
        [$key, $plainTextKey] = $this->makeKey($user);
        $idempotencyKey = (string) Str::uuid();
        $headers = [
            'Authorization' => 'Bearer '.$plainTextKey,
            'Idempotency-Key' => $idempotencyKey,
        ];

        $first = $this->withHeaders($headers)->postJson('/api/v1/verifications', ['email' => 'broken-address']);
        $verificationId = $first->assertOk()->json('data.id');
        $this->assertSame('Dirty', $first->json('data.status'));
        $this->assertSame('syntax', $first->json('data.evidence.0.layer'));
        $this->assertSame('php_filter_var', $first->json('data.evidence.0.source'));
        $this->assertSame(2, $first->json('remaining_credits'));

        $second = $this->withHeaders($headers)->postJson('/api/v1/verifications', ['email' => 'broken-address']);
        $second->assertOk()->assertJsonPath('data.id', $verificationId);

        $this->assertSame(2, $user->fresh()->credits);
        $this->assertSame(1, $user->verifications()->count());
        $this->assertSame(1, ApiUsageLog::query()->where('api_key_id', $key->id)->count());
        $this->assertSame(hash('sha256', $plainTextKey), $key->fresh()->key_hash);
    }

    public function test_admin_api_verification_is_unlimited_at_zero_credits(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true, 'credits' => 0]);
        [$key, $plainTextKey] = $this->makeKey($admin);
        $headers = [
            'Authorization' => 'Bearer '.$plainTextKey,
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $response = $this->withHeaders($headers)->postJson('/api/v1/verifications', ['email' => 'person@example.test']);

        $response->assertOk()
            ->assertJsonPath('remaining_credits', 0)
            ->assertJsonPath('unlimited_verifications', true);
        $this->assertSame(0, $admin->fresh()->credits);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $admin->id,
            'amount' => 0,
            'reason' => 'admin_unlimited_verification',
        ]);
        $this->assertSame(1, CreditTransaction::query()->count());
        $this->assertSame(1, ApiUsageLog::query()->where('api_key_id', $key->id)->count());
    }

    public function test_bulk_api_list_is_idempotent_and_scoped_to_the_api_key_owner(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        [, $plainTextKey] = $this->makeKey($owner);
        [, $otherKey] = $this->makeKey($other);
        $headers = [
            'Authorization' => 'Bearer '.$plainTextKey,
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        $first = $this->withHeaders($headers)->postJson('/api/v1/verifications/bulk', [
            'emails' => ['one@example.test', 'two@example.test'],
        ]);
        $listId = $first->assertStatus(202)->json('list_id');
        $first->assertJsonPath('status', 'queued');

        $second = $this->withHeaders($headers)->postJson('/api/v1/verifications/bulk', [
            'emails' => ['one@example.test', 'two@example.test'],
        ]);
        $second->assertStatus(202)->assertJsonPath('list_id', $listId);
        $this->assertSame(1, EmailList::query()->count());
        $this->assertSame(1, ApiUsageLog::query()->count());

        $this->withHeaders(['Authorization' => 'Bearer '.$otherKey])
            ->getJson('/api/v1/lists/'.$listId)
            ->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer '.$plainTextKey])
            ->getJson('/api/v1/lists/'.$listId)
            ->assertOk()
            ->assertJsonPath('total_rows', 2);
    }

    public function test_revoked_api_key_is_rejected(): void
    {
        $user = User::factory()->create();
        [$key, $plainTextKey] = $this->makeKey($user);
        $key->forceFill(['revoked_at' => now()])->save();

        $this->withHeaders(['Authorization' => 'Bearer '.$plainTextKey])
            ->postJson('/api/v1/verifications', ['email' => 'broken-address'])
            ->assertUnauthorized();
    }

    private function makeKey(User $user): array
    {
        $plainTextKey = 'mg_live_'.Str::random(48);
        $key = $user->apiKeys()->create([
            'name' => 'Test integration',
            'key_prefix' => substr($plainTextKey, 0, 16),
            'key_hash' => hash('sha256', $plainTextKey),
            'abilities' => ['verify:single', 'verify:bulk'],
        ]);

        return [$key, $plainTextKey];
    }
}
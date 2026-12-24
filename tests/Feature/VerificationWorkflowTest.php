<?php

namespace Tests\Feature;

use App\Models\CreditTransaction;
use App\Models\EmailVerification;
use App\Models\User;
use App\Jobs\EnrichEmailVerification;
use App\Services\DomainDnsService;
use App\Services\EmailVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_grants_credits_and_records_the_transaction(): void
    {
        $response = $this->post('/register', [
            'name' => 'Avery Chen',
            'email' => 'avery@example.test',
            'password' => 'StrongPassword1',
            'password_confirmation' => 'StrongPassword1',
        ]);

        $user = User::query()->where('email', 'avery@example.test')->firstOrFail();

        $response->assertRedirect(route('dashboard'));
        $this->assertSame(25, $user->credits);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $user->id,
            'amount' => 25,
            'reason' => 'signup_allowance',
            'balance_after' => 25,
        ]);
    }

    public function test_retried_single_check_does_not_deduct_credits_twice(): void
    {
        $user = User::factory()->create(['credits' => 3]);
        $key = (string) Str::uuid();
        $payload = ['email' => 'not-an-email', 'idempotency_key' => $key];

        $first = $this->actingAs($user)->post('/verify', $payload);
        $first->assertRedirect();
        $verificationId = EmailVerification::query()->value('id');

        $second = $this->post('/verify', $payload);
        $second->assertRedirect(route('verifications.show', $verificationId));

        $this->assertSame(2, $user->fresh()->credits);
        $this->assertSame(1, EmailVerification::query()->count());
        $this->assertSame(1, CreditTransaction::query()->where('reason', 'single_email_verification')->count());
        $this->assertDatabaseHas('email_verifications', [
            'id' => $verificationId,
            'status' => EmailVerification::STATUS_DIRTY,
            'syntax_status' => 'fail',
            'smtp_status' => 'not_checked',
        ]);
        $this->assertDatabaseHas('verification_evidence', [
            'email_verification_id' => $verificationId,
            'layer' => 'syntax',
            'source' => 'php_filter_var',
            'status' => 'fail',
            'is_conclusive' => true,
        ]);
    }

    public function test_admin_can_verify_with_zero_credits_without_deducting_balance(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true, 'credits' => 0]);
        $idempotencyKey = (string) Str::uuid();
        $payload = ['email' => 'person@example.test', 'idempotency_key' => $idempotencyKey];

        $first = $this->actingAs($admin)->post('/verify', $payload);
        $verificationId = EmailVerification::query()->value('id');
        $first->assertRedirect(route('verifications.show', $verificationId));
        $this->post('/verify', $payload)->assertRedirect(route('verifications.show', $verificationId));

        $this->assertSame(0, $admin->fresh()->credits);
        $this->assertSame(1, $admin->verifications()->count());
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $admin->id,
            'email_verification_id' => $verificationId,
            'amount' => 0,
            'balance_after' => 0,
            'reason' => 'admin_unlimited_verification',
        ]);
        $this->assertSame(1, $admin->creditTransactions()->count());
    }

    public function test_verification_result_is_not_visible_to_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $verification = $owner->verifications()->create([
            'email' => 'invalid',
            'syntax_status' => 'fail',
            'status' => EmailVerification::STATUS_DIRTY,
        ]);

        $this->actingAs($otherUser)
            ->get(route('verifications.show', $verification))
            ->assertNotFound();
    }

    public function test_result_page_shows_quality_and_mailbox_confidence_separately(): void
    {
        $user = User::factory()->create();
        $verification = $user->verifications()->create([
            'email' => 'person@example.test', 'syntax_status' => 'pass', 'domain_status' => 'pass',
            'mx_status' => 'pass', 'smtp_status' => 'accepted', 'mailbox_confidence' => 'unconfirmed',
            'status' => EmailVerification::STATUS_CLEAN,
            'remarks' => 'No known negative signals were found; SMTP does not confirm mailbox existence.',
        ]);

        $this->actingAs($user)
            ->get(route('verifications.show', $verification))
            ->assertOk()
            ->assertSee('Clean')
            ->assertSee('Mailbox: Unconfirmed')
            ->assertSee('Clean means no known negative signals were found.')
            ->assertSee('Acceptance is inconclusive and never proves mailbox existence');
    }

    public function test_invalid_syntax_is_dirty_and_never_marked_clean(): void
    {
        $result = app(EmailVerificationService::class)->verify('broken-address');

        $this->assertSame(EmailVerification::STATUS_DIRTY, $result['status']);
        $this->assertSame('fail', $result['syntax_status']);
        $this->assertSame('not_checked', $result['smtp_status']);
    }

    public function test_valid_single_check_defers_dns_to_the_queue_instead_of_blocking_http(): void
    {
        Queue::fake();
        $user = User::factory()->create(['credits' => 2]);
        $dns = \Mockery::mock(DomainDnsService::class);
        $dns->shouldNotReceive('lookup');
        $this->app->instance(DomainDnsService::class, $dns);

        $response = $this->actingAs($user)->post('/verify', [
            'email' => 'person@example.test',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $verification = EmailVerification::query()->firstOrFail();

        $response->assertRedirect(route('verifications.show', $verification));
        $this->assertSame('not_checked', $verification->domain_status);
        $this->assertSame('Unknown', $verification->status);
        Queue::assertPushed(EnrichEmailVerification::class, fn ($job): bool => $job->verificationId === $verification->id);
        $this->get(route('verifications.progress', $verification))
            ->assertOk()
            ->assertJsonPath('pending', true);
    }
}
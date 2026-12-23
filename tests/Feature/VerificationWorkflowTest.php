<?php

namespace Tests\Feature;

use App\Models\CreditTransaction;
use App\Models\EmailVerification;
use App\Models\User;
use App\Services\EmailVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_invalid_syntax_is_dirty_and_never_marked_clean(): void
    {
        $result = app(EmailVerificationService::class)->verify('broken-address');

        $this->assertSame(EmailVerification::STATUS_DIRTY, $result['status']);
        $this->assertSame('fail', $result['syntax_status']);
        $this->assertSame('not_checked', $result['smtp_status']);
    }
}
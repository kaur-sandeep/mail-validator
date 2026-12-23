<?php

namespace Tests\Feature;

use App\Models\CreditTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_access_administration(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.index'))
            ->assertForbidden();
    }

    public function test_admin_credit_adjustment_updates_balance_and_records_actor(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['credits' => 12]);

        $this->actingAs($admin)
            ->post(route('admin.users.credits', $user), ['amount' => 8, 'reason' => 'Support adjustment'])
            ->assertRedirect();

        $this->assertSame(20, $user->fresh()->credits);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $user->id,
            'admin_user_id' => $admin->id,
            'amount' => 8,
            'balance_after' => 20,
            'reason' => 'Support adjustment',
        ]);
        $this->assertSame(1, CreditTransaction::query()->where('admin_user_id', $admin->id)->count());
    }
}
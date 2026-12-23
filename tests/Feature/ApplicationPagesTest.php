<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_workspace_pages_render(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Verification overview');
        $this->actingAs($user)->get(route('verifications.create'))->assertOk()->assertSee('Verify an email address');
        $this->actingAs($user)->get(route('lists.create'))->assertOk()->assertSee('Upload an email list');
        $this->actingAs($user)->get(route('settings.api-keys'))->assertOk()->assertSee('API keys');
        $this->actingAs($user)->get(route('settings.suppressions'))->assertOk()->assertSee('Suppression list');
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Update your account details');
    }

    public function test_administrator_console_renders_for_an_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.index'))->assertOk()->assertSee('Administration');
    }
}
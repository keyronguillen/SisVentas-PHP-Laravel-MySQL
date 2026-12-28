<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_user_cannot_get_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->followingRedirects()->get(route('dashboard'))->assertSee(__('auth.inactive'));
        $this->assertGuest();
    }

    public function test_deactivating_a_user_ends_their_open_session_until_reactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        Livewire::actingAs($admin)->test('pages::users.index')->call('toggleActive', $user->id);
        $this->actingAs($user->refresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        Livewire::actingAs($admin)->test('pages::users.index')->call('toggleActive', $user->id);
        $this->actingAs($user->refresh())->get(route('dashboard'))->assertOk();
    }

    public function test_livewire_requests_from_an_inactive_user_are_rejected(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->withHeader('X-Livewire', '1')
            ->get(route('dashboard'))
            ->assertStatus(419);

        $this->assertGuest();
    }
}

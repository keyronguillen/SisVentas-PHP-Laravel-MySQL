<?php

namespace Tests\Feature\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ManageUsersTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = 'pages::users.index';

    public function test_admin_can_open_the_page_and_sees_the_menu_link(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('users.index'))->assertOk()->assertSee('Nuevo usuario');
        $this->get(route('dashboard'))->assertSee(route('users.index'));
    }

    #[TestWith([Role::Seller])]
    #[TestWith([Role::Warehouse])]
    public function test_other_roles_cannot_manage_users(Role $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('users.index'))->assertForbidden()->assertSee('No tienes permiso para hacer esto.');
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('users.index'));
        Livewire::test(self::PAGE)->assertForbidden();
    }

    public function test_losing_the_role_blocks_actions_on_an_open_page(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $page = Livewire::actingAs($admin)->test(self::PAGE);

        $admin->role = Role::Seller;
        $admin->save();

        $page->call('toggleActive', $target->id)->assertForbidden();
        $this->assertTrue($target->refresh()->is_active);
    }

    public function test_admin_can_create_a_user_who_can_log_in(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(self::PAGE)
            ->call('create')
            ->set('name', 'Ana Mora')
            ->set('email', ' Ana@Example.com ')
            ->set('role', Role::Warehouse->value)
            ->set('password', 'clave-segura-1')
            ->set('password_confirmation', 'clave-segura-1')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'ana@example.com')->sole();
        $this->assertSame(Role::Warehouse, $user->role);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'clave-segura-1']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_data_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(self::PAGE)
            ->call('create')
            ->set('email', $admin->email)
            ->set('role', 'jefe')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'email' => 'unique', 'role', 'password' => 'required']);

        $this->assertSame(1, User::count());
    }

    public function test_editing_without_a_password_keeps_the_current_one(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(self::PAGE)
            ->call('edit', $user->id)
            ->assertSet('email', $user->email)
            ->set('name', 'Otro Nombre')
            ->set('role', Role::Admin->value)
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Otro Nombre', $user->name);
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_admin_can_reset_a_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(self::PAGE)
            ->call('edit', $user->id)
            ->set('password', 'clave-nueva-1')
            ->set('password_confirmation', 'clave-nueva-1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('clave-nueva-1', $user->refresh()->password));
    }

    public function test_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $page = Livewire::actingAs($admin)->test(self::PAGE);

        $page->call('edit', $admin->id)->set('role', Role::Seller->value)->call('save')->assertHasNoErrors();
        $page->call('toggleActive', $admin->id)->assertForbidden();

        $admin->refresh();
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_search_filters_by_name_or_email(): void
    {
        User::factory()->create(['name' => 'Beatriz Solano', 'email' => 'bea@example.com']);
        User::factory()->create(['name' => 'Carlos Rojas', 'email' => 'carlos@example.com']);

        Livewire::actingAs(User::factory()->admin()->create())->test(self::PAGE)
            ->set('search', 'solano')->assertSee('Beatriz Solano')->assertDontSee('Carlos Rojas')
            ->set('search', 'carlos@')->assertSee('Carlos Rojas')->assertDontSee('Beatriz Solano');
    }
}

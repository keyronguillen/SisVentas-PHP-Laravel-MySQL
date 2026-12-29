<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogAccessTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTES = ['sales.index', 'purchases.index', 'payables.index', 'categories.index', 'products.index', 'suppliers.index', 'customers.index', 'users.index', 'business.edit'];

    /**
     * @return array<string, array{Role, list<string>}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin, self::ROUTES],
            'almacén' => [Role::Warehouse, ['purchases.index', 'payables.index', 'categories.index', 'products.index', 'suppliers.index']],
            'vendedor' => [Role::Seller, ['sales.index', 'customers.index']],
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    #[DataProvider('roles')]
    public function test_each_role_opens_and_sees_only_its_modules(Role $role, array $allowed): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $home = $this->get(route('dashboard'))->assertOk();

        foreach (self::ROUTES as $route) {
            if (in_array($route, $allowed, true)) {
                $this->get(route($route))->assertOk();
                $home->assertSee(route($route));
            } else {
                $this->get(route($route))->assertForbidden();
                $home->assertDontSee(route($route));
            }
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (self::ROUTES as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }
}

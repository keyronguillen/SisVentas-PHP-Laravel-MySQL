<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_the_admin_only_once_and_keeps_their_password(): void
    {
        config(['sisventas.admin.email' => 'admin@example.test', 'sisventas.admin.password' => 'primera-clave']);
        $this->seed(DatabaseSeeder::class);

        config(['sisventas.admin.password' => 'otra-clave']);
        $this->seed(DatabaseSeeder::class);

        $admin = User::sole();
        $this->assertSame('admin@example.test', $admin->email);
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue(Hash::check('primera-clave', $admin->password));
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}

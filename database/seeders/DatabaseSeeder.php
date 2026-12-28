<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Crea el administrador inicial. Si ya existe, no lo modifica.
     */
    public function run(): void
    {
        $email = config()->string('sisventas.admin.email');

        if (User::where('email', $email)->exists()) {
            return;
        }

        $configured = config('sisventas.admin.password');
        $password = is_string($configured) && $configured !== '' ? $configured : Str::password(16);

        $admin = new User([
            'name' => config()->string('sisventas.admin.name'),
            'email' => $email,
            'password' => $password,
        ]);
        $admin->role = Role::Admin;
        $admin->save();

        if ($password !== $configured) {
            $this->command->warn("Contraseña generada para {$email}: {$password}");
        }
    }
}

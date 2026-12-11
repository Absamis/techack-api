<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Seed a default administrator account when none exists.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@hackit.test')],
            [
                'name' => env('ADMIN_NAME', 'Platform Admin'),
                'role' => UserRole::Admin,
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make((string) env('ADMIN_PASSWORD', 'Admin12345!')),
            ]
        );
    }
}

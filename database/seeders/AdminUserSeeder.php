<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = 'admin@example.com';

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->warn("Admin user {$email} already exists.");

            return;
        }

        $password = Str::password(24);

        User::query()->create([
            'name' => 'Administrator',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->command?->info('Created initial admin user.');
        $this->command?->line("Email: {$email}");
        $this->command?->line("Password: {$password}");
        $this->command?->warn('Store this password now. It will not be shown again.');
    }
}

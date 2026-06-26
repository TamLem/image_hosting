<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateAdminUser extends Command
{
    protected $signature = 'image-service:admin:create
        {--email= : Administrator email address}
        {--name=Administrator : Administrator display name}
        {--force : Allow creating another administrator when one already exists}';

    protected $description = 'Create a database-backed image-service administrator';

    public function handle(): int
    {
        if (User::query()->where('is_admin', true)->exists() && ! $this->option('force')) {
            $this->error('An administrator already exists. Use --force to create another.');

            return self::FAILURE;
        }

        $email = $this->option('email');

        if (! is_string($email) || $email === '') {
            $email = $this->ask('Admin email');
        }

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid admin email is required.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error("A user with email {$email} already exists.");

            return self::FAILURE;
        }

        $name = $this->option('name');
        $name = is_string($name) && $name !== '' ? $name : 'Administrator';
        $password = Str::password(24);

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->info('Created administrator.');
        $this->line("Email: {$email}");
        $this->line("Password: {$password}");
        $this->warn('Store this password now. It will not be shown again.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class DeployImageService extends Command
{
    protected $signature = 'image-service:deploy
        {--fresh : Drop all tables before running migrations. Use only when resetting the database.}
        {--force : Run migrations in production without confirmation.}';

    protected $description = 'Run app-level deployment tasks for Plesk Laravel Toolkit';

    public function handle(): int
    {
        $this->warn('Composer install is not run by this command. Run Composer from Laravel Toolkit before this command if dependencies changed.');

        if (! $this->callStep('Entering maintenance mode', 'down', [], allowFailure: true)) {
            return self::FAILURE;
        }

        try {
            $migrationCommand = $this->option('fresh') ? 'migrate:fresh' : 'migrate';
            $migrationParams = ['--force' => (bool) $this->option('force')];

            if ($this->option('fresh')) {
                $migrationParams['--seed'] = true;
            }

            if (! $this->callStep('Running database migrations', $migrationCommand, $migrationParams)) {
                return self::FAILURE;
            }

            if (! $this->option('fresh') && ! $this->callStep('Seeding ecommerce variants', 'db:seed', [
                '--class' => 'VariantSeeder',
                '--force' => true,
            ])) {
                return self::FAILURE;
            }

            if (! $this->callStep('Creating public storage link', 'storage:link', [], allowFailure: true)) {
                return self::FAILURE;
            }

            if (! $this->linkPublicImages()) {
                return self::FAILURE;
            }

            foreach ([
                'Clearing optimized caches' => 'optimize:clear',
                'Caching configuration' => 'config:cache',
                'Caching routes' => 'route:cache',
                'Caching views' => 'view:cache',
                'Checking image service readiness' => 'image-service:check',
            ] as $label => $command) {
                if (! $this->callStep($label, $command)) {
                    return self::FAILURE;
                }
            }
        } finally {
            $this->callStep('Leaving maintenance mode', 'up', [], allowFailure: true);
        }

        $this->newLine();
        $this->info('Deployment tasks completed.');

        return self::SUCCESS;
    }

    private function linkPublicImages(): bool
    {
        $link = public_path('images');
        $target = storage_path('app/public/images');

        $this->newLine();
        $this->components->twoColumnDetail(
            'Creating public image link',
            '<fg=gray>public/images -> storage/app/public/images</>',
        );

        if (is_link($link)) {
            if (readlink($link) === $target) {
                return true;
            }

            unlink($link);
        } elseif (file_exists($link)) {
            $this->error("Cannot create public image link because {$link} already exists.");

            return false;
        }

        if (! is_dir($target) && ! mkdir($target, 0755, true) && ! is_dir($target)) {
            $this->error("Cannot create image storage directory: {$target}");

            return false;
        }

        if (! symlink($target, $link)) {
            $this->error("Cannot create public image link: {$link}");

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function callStep(string $label, string $command, array $parameters = [], bool $allowFailure = false): bool
    {
        $this->newLine();
        $this->components->twoColumnDetail($label, "<fg=gray>php artisan {$command}</>");

        $exitCode = $this->call($command, $parameters);

        if ($exitCode !== self::SUCCESS && ! $allowFailure) {
            $this->error("Step failed: {$label}");

            return false;
        }

        return true;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\System\ReadinessProbe;
use Illuminate\Console\Command;

class CheckImageService extends Command
{
    protected $signature = 'image-service:check';

    protected $description = 'Check database, storage, image processing, and delivery readiness';

    public function handle(ReadinessProbe $probe): int
    {
        $result = $probe->inspect();
        $delivery = $this->deliveryCheck();

        $this->components->twoColumnDetail(
            'Database',
            $result['checks']['database']['ready'] ? '<fg=green>READY</>' : '<fg=red>FAILED</>',
        );

        foreach ($result['checks']['storage']['disks'] as $disk => $check) {
            $this->components->twoColumnDetail(
                "Storage: {$disk}",
                $check['ready'] ? '<fg=green>READY</>' : '<fg=red>FAILED</>',
            );
        }

        $processor = $result['checks']['image_processor'];
        $this->components->twoColumnDetail(
            'Image processor',
            $processor['ready']
                ? sprintf('<fg=green>READY</> (%s, WebP)', $processor['driver'])
                : '<fg=red>FAILED</>',
        );

        $this->components->twoColumnDetail(
            'Static delivery',
            $delivery['ready'] ? '<fg=green>READY</>' : '<fg=red>FAILED</>',
        );

        if (! $result['ready'] || ! $delivery['ready']) {
            $this->newLine();
            $this->error('The image service is not ready.');

            if ($delivery['detail'] !== null) {
                $this->line($delivery['detail']);
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('The image service is ready.');

        return self::SUCCESS;
    }

    /**
     * @return array{ready: bool, detail: string|null}
     */
    private function deliveryCheck(): array
    {
        $publicStorage = public_path('storage');
        $expectedTarget = storage_path('app/public');

        if (! is_link($publicStorage)) {
            return [
                'ready' => false,
                'detail' => 'Missing public/storage symlink. Run: php artisan storage:link',
            ];
        }

        $actualTarget = realpath($publicStorage);
        $expectedTarget = realpath($expectedTarget);

        if ($actualTarget === false || $expectedTarget === false || $actualTarget !== $expectedTarget) {
            return [
                'ready' => false,
                'detail' => 'public/storage does not point to storage/app/public. Recreate it with: php artisan storage:link',
            ];
        }

        return ['ready' => true, 'detail' => null];
    }
}

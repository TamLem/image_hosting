<?php

namespace App\Console\Commands;

use App\Services\System\ReadinessProbe;
use Illuminate\Console\Command;

class CheckImageService extends Command
{
    protected $signature = 'image-service:check';

    protected $description = 'Check database, storage, and image processing readiness';

    public function handle(ReadinessProbe $probe): int
    {
        $result = $probe->inspect();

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

        if (! $result['ready']) {
            $this->newLine();
            $this->error('The image service is not ready.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('The image service is ready.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReadinessProbe
{
    public function __construct(
        private readonly ImageProcessorProbe $imageProcessor,
    ) {}

    /**
     * @return array{ready: bool, checks: array<string, array<string, mixed>>}
     */
    public function inspect(): array
    {
        $checks = [
            'database' => $this->databaseCheck(),
            'storage' => $this->storageCheck(),
            'image_processor' => $this->imageProcessor->inspect(),
        ];

        return [
            'ready' => collect($checks)->every(fn (array $check): bool => $check['ready'] === true),
            'checks' => $checks,
        ];
    }

    /**
     * @return array{ready: bool, detail: string|null}
     */
    private function databaseCheck(): array
    {
        try {
            DB::select('select 1');

            return ['ready' => true, 'detail' => null];
        } catch (Throwable $exception) {
            return ['ready' => false, 'detail' => $exception->getMessage()];
        }
    }

    /**
     * @return array{ready: bool, disks: array<string, array{ready: bool, detail: string|null}>}
     */
    private function storageCheck(): array
    {
        $disks = array_filter([
            config('image_service.storage.sources_disk'),
            config('image_service.storage.temporary_disk'),
            config('image_service.storage.public_disk'),
        ]);

        $results = [];

        foreach ($disks as $disk) {
            $probePath = sprintf('.health/%s.tmp', bin2hex(random_bytes(8)));

            try {
                Storage::disk($disk)->put($probePath, 'ready');

                if (Storage::disk($disk)->get($probePath) !== 'ready') {
                    throw new \RuntimeException('Read-back did not match.');
                }

                Storage::disk($disk)->delete($probePath);
                $results[$disk] = ['ready' => true, 'detail' => null];
            } catch (Throwable $exception) {
                $results[$disk] = ['ready' => false, 'detail' => $exception->getMessage()];
            }
        }

        return [
            'ready' => $results !== [] && collect($results)->every(
                fn (array $result): bool => $result['ready'] === true
            ),
            'disks' => $results,
        ];
    }
}

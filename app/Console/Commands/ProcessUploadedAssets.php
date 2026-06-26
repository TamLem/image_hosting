<?php

namespace App\Console\Commands;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Services\Media\AssetVariantProcessor;
use Illuminate\Console\Command;

class ProcessUploadedAssets extends Command
{
    protected $signature = 'image-service:process-assets {--limit=5 : Maximum uploaded assets to process}';

    protected $description = 'Process uploaded image assets into WebP variants';

    public function handle(AssetVariantProcessor $processor): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $assets = MediaAsset::query()
            ->where('status', MediaAssetStatus::Uploaded)
            ->oldest()
            ->limit($limit)
            ->get();

        if ($assets->isEmpty()) {
            $this->info('No uploaded assets are ready for processing.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($assets as $asset) {
            try {
                $processor->process($asset);
                $this->line("Processed asset {$asset->id}.");
            } catch (\Throwable $exception) {
                $failed++;
                $this->error("Failed processing asset {$asset->id}: {$exception->getMessage()}");
            }
        }

        $processed = $assets->count() - $failed;
        $this->info("Processed {$processed} asset(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

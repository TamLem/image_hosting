<?php

namespace App\Jobs;

use App\Models\MediaAsset;
use App\Services\Media\AssetVariantProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMediaAssetVariants implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $assetId) {}

    public function handle(AssetVariantProcessor $processor): void
    {
        $asset = MediaAsset::query()->find($this->assetId);

        if (! $asset instanceof MediaAsset) {
            return;
        }

        $processor->process($asset);
    }
}

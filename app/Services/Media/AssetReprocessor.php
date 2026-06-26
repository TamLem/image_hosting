<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssetReprocessor
{
    public function __construct(private AssetVariantProcessor $processor) {}

    public function retry(MediaAsset $asset): MediaAsset
    {
        if ($asset->status !== MediaAssetStatus::Failed) {
            abort(Response::HTTP_CONFLICT, 'Only failed assets can be retried.');
        }

        $this->processor->generateAll($asset);

        return $asset->refresh();
    }
}

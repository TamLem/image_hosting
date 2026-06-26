<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use Illuminate\Support\Facades\Storage;

final readonly class AssetRepresentation
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(MediaAsset $asset): array
    {
        $asset->loadMissing('variants');

        return [
            'assetId' => $asset->id,
            'assetReference' => AssetReference::image($asset->id)->canonical(),
            'ownerUserId' => $asset->owner_user_id,
            'status' => $asset->status->value,
            'source' => [
                'originalFilename' => $asset->original_filename,
                'mediaType' => $asset->detected_media_type,
                'width' => $asset->source_width,
                'height' => $asset->source_height,
                'bytes' => $asset->source_bytes,
                'checksum' => $asset->source_checksum,
                'path' => $asset->source_storage_path,
                'url' => $asset->source_storage_path === null
                    ? null
                    : Storage::disk(config('image_service.storage.public_disk'))->url($asset->source_storage_path),
            ],
            'variants' => $this->variants($asset),
            'variantSnapshot' => $asset->variant_snapshot,
            'failure' => $asset->failure_code === null ? null : [
                'code' => $asset->failure_code,
                'detail' => $asset->failure_detail,
            ],
            'timestamps' => [
                'createdAt' => $asset->created_at?->toJSON(),
                'updatedAt' => $asset->updated_at?->toJSON(),
                'readyAt' => $asset->ready_at?->toJSON(),
                'deletedAt' => $asset->deleted_at?->toJSON(),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function variants(MediaAsset $asset): array
    {
        if ($asset->status === MediaAssetStatus::Deleted) {
            return [];
        }

        return $asset->variants
            ->sortBy([
                ['variant_name', 'asc'],
                ['format', 'asc'],
            ])
            ->map(fn (MediaAssetVariant $variant): array => [
                'name' => $variant->variant_name,
                'format' => $variant->format,
                'width' => $variant->width,
                'height' => $variant->height,
                'bytes' => $variant->bytes,
                'checksum' => $variant->checksum,
                'path' => $variant->storage_path,
                'url' => Storage::disk(config('image_service.storage.public_disk'))->url($variant->storage_path),
            ])
            ->values()
            ->all();
    }
}

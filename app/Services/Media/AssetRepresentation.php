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

        $generated = $asset->variants
            ->keyBy('variant_name');

        return collect($asset->variant_snapshot)
            ->sortBy('name')
            ->map(function (array $variant) use ($asset, $generated): array {
                $cached = $generated->get($variant['name']);

                return [
                    'name' => $variant['name'],
                    'width' => $cached instanceof MediaAssetVariant ? $cached->width : $variant['width'],
                    'height' => $cached instanceof MediaAssetVariant ? $cached->height : $variant['height'],
                    'bytes' => $cached instanceof MediaAssetVariant ? $cached->bytes : null,
                    'checksum' => $cached instanceof MediaAssetVariant ? $cached->checksum : null,
                    'path' => $cached instanceof MediaAssetVariant ? $cached->storage_path : AssetStoragePath::publicVariant($asset->id, $variant['name']),
                    'url' => route('media.assets.variant', [
                        'asset' => $asset->id,
                        'variant' => $variant['name'],
                    ]),
                    'cached' => $cached instanceof MediaAssetVariant,
                ];
            })
            ->values()
            ->all();
    }
}

<?php

namespace App\Services\Media;

use App\Enums\MediaPurpose;
use App\Models\Variant;
use Illuminate\Support\Collection;

final class VariantRegistry
{
    /**
     * @return list<array<string, bool|int|string>>
     */
    public function snapshotForPurpose(MediaPurpose $purpose): array
    {
        return $this->enabledForPurpose($purpose)
            ->map(fn (Variant $variant): array => [
                'name' => $variant->name,
                'width' => $variant->width,
                'height' => $variant->height,
                'fit' => $variant->fit->value,
                'crop_position' => $variant->crop_position,
                'allow_upscale' => $variant->allow_upscale,
                'webp_quality' => $variant->webp_quality,
                'jpeg_quality' => $variant->jpeg_quality,
                'png_compression' => $variant->png_compression,
                'preserve_transparency' => $variant->preserve_transparency,
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Variant>
     */
    private function enabledForPurpose(MediaPurpose $purpose): Collection
    {
        return Variant::query()
            ->where('enabled', true)
            ->whereHas('purposes', fn ($query) => $query->where('purpose', $purpose->value))
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }
}

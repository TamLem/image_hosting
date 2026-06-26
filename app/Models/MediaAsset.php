<?php

namespace App\Models;

use App\Enums\MediaAssetStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use LogicException;

#[Fillable([
    'owner_user_id',
    'variant_snapshot',
    'status',
    'original_filename',
    'detected_media_type',
    'source_width',
    'source_height',
    'source_bytes',
    'source_checksum',
    'source_storage_path',
    'public_base_path',
    'failure_code',
    'failure_detail',
    'ready_at',
    'deleted_at',
])]
class MediaAsset extends Model
{
    use HasUlids;

    protected static function booted(): void
    {
        static::updating(function (self $asset): void {
            if (! $asset->isDirty('status')) {
                return;
            }

            $original = $asset->getRawOriginal('status');
            $from = $original instanceof MediaAssetStatus
                ? $original
                : MediaAssetStatus::from($original);

            if (! $from->canTransitionTo($asset->status)) {
                throw new LogicException("Invalid media asset status transition from {$from->value} to {$asset->status->value}.");
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => MediaAssetStatus::class,
            'variant_snapshot' => 'array',
            'source_width' => 'integer',
            'source_height' => 'integer',
            'source_bytes' => 'integer',
            'ready_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MediaAssetVariant::class, 'asset_id');
    }

    public function uploadIntents(): HasMany
    {
        return $this->hasMany(MediaUploadIntent::class, 'asset_id');
    }

    public function uploadIntent(): HasOne
    {
        return $this->hasOne(MediaUploadIntent::class, 'asset_id');
    }

    public function transitionTo(MediaAssetStatus $status): self
    {
        $this->status = $status;

        if ($status === MediaAssetStatus::Ready) {
            $this->ready_at ??= now();
            $this->deleted_at = null;
        }

        if ($status === MediaAssetStatus::Deleted) {
            $this->deleted_at = now();
        }

        $this->save();

        return $this->refresh();
    }

    public function sourcePublicUrl(): ?string
    {
        if ($this->source_storage_path === null || $this->status === MediaAssetStatus::Deleted) {
            return null;
        }

        return Storage::disk(config('image_service.storage.public_disk'))->url($this->source_storage_path);
    }
}

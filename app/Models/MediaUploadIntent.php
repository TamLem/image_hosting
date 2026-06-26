<?php

namespace App\Models;

use App\Enums\MediaPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'asset_id',
    'owner_store_id',
    'created_by_user_id',
    'service_client_id',
    'idempotency_key',
    'purpose',
    'variant_snapshot',
    'upload_token_hash',
    'declared_filename',
    'declared_media_type',
    'declared_bytes',
    'expires_at',
    'used_at',
])]
class MediaUploadIntent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $hidden = ['upload_token_hash'];

    protected function casts(): array
    {
        return [
            'purpose' => MediaPurpose::class,
            'declared_bytes' => 'integer',
            'variant_snapshot' => 'array',
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'asset_id');
    }
}

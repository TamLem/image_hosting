<?php

namespace App\Models;

use App\Enums\MediaPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['variant_id', 'purpose'])]
class VariantPurpose extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['purpose' => MediaPurpose::class];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}

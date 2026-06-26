<?php

namespace App\Models;

use App\Enums\VariantFit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'name',
    'width',
    'height',
    'fit',
    'crop_position',
    'allow_upscale',
    'webp_quality',
    'jpeg_quality',
    'png_compression',
    'preserve_transparency',
    'display_order',
    'enabled',
])]
class Variant extends Model
{
    use HasUlids;

    protected static function booted(): void
    {
        static::saving(function (self $variant): void {
            $validator = validator($variant->attributesToArray(), [
                'name' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:100'],
                'width' => ['required', 'integer', 'between:1,10000'],
                'height' => ['required', 'integer', 'between:1,10000'],
                'fit' => ['required', 'in:cover,contain'],
                'crop_position' => ['required', 'in:center'],
                'webp_quality' => ['required', 'integer', 'between:1,100'],
                'jpeg_quality' => ['required', 'integer', 'between:1,100'],
                'png_compression' => ['required', 'integer', 'between:0,9'],
            ]);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'fit' => VariantFit::class,
            'allow_upscale' => 'boolean',
            'preserve_transparency' => 'boolean',
            'enabled' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
            'webp_quality' => 'integer',
            'jpeg_quality' => 'integer',
            'png_compression' => 'integer',
            'display_order' => 'integer',
        ];
    }

    public function purposes(): HasMany
    {
        return $this->hasMany(VariantPurpose::class);
    }
}

<?php

namespace App\Models;

use App\Enums\VariantFit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'name',
    'width',
    'height',
    'fit',
    'crop_position',
    'allow_upscale',
    'webp_quality',
    'preserve_transparency',
    'display_order',
    'enabled',
    'retired_at',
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
            'retired_at' => 'immutable_datetime',
            'width' => 'integer',
            'height' => 'integer',
            'webp_quality' => 'integer',
            'display_order' => 'integer',
        ];
    }
}

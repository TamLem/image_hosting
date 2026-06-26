<?php

namespace Database\Seeders;

use App\Enums\VariantFit;
use App\Models\Variant;
use Illuminate\Database\Seeder;

class VariantSeeder extends Seeder
{
    public function run(): void
    {
        $variants = [
            ['pd', 400, 400, VariantFit::Cover],
            ['pdm', 396, 396, VariantFit::Cover],
            ['pdt', 100, 100, VariantFit::Cover],
            ['pt', 306, 306, VariantFit::Cover],
            ['public', 1366, 768, VariantFit::Contain],
            ['scoverd', 1406, 351, VariantFit::Cover],
            ['scoverm', 396, 192, VariantFit::Cover],
            ['scpt', 125, 125, VariantFit::Cover],
            ['slogo', 88, 88, VariantFit::Cover],
        ];

        foreach ($variants as $order => [$name, $width, $height, $fit]) {
            Variant::query()->updateOrCreate(
                ['name' => $name],
                [
                    'width' => $width,
                    'height' => $height,
                    'fit' => $fit,
                    'crop_position' => 'center',
                    'allow_upscale' => false,
                    'webp_quality' => 82,
                    'jpeg_quality' => 85,
                    'png_compression' => 6,
                    'preserve_transparency' => true,
                    'display_order' => $order,
                    'enabled' => true,
                ],
            );
        }
    }
}

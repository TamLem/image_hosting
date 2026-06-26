<?php

namespace Database\Seeders;

use App\Enums\MediaPurpose;
use App\Enums\VariantFit;
use App\Models\Variant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VariantSeeder extends Seeder
{
    public function run(): void
    {
        $variants = [
            ['pd', 400, 400, VariantFit::Cover, [MediaPurpose::Product, MediaPurpose::Variant]],
            ['pdm', 396, 396, VariantFit::Cover, [MediaPurpose::Product, MediaPurpose::Variant]],
            ['pdt', 100, 100, VariantFit::Cover, [MediaPurpose::Product, MediaPurpose::Variant]],
            ['pt', 306, 306, VariantFit::Cover, [MediaPurpose::Product, MediaPurpose::Variant]],
            ['public', 1366, 768, VariantFit::Contain, [MediaPurpose::Product, MediaPurpose::Variant]],
            ['scoverd', 1406, 351, VariantFit::Cover, [MediaPurpose::Banner]],
            ['scoverm', 396, 192, VariantFit::Cover, [MediaPurpose::Banner]],
            ['scpt', 125, 125, VariantFit::Cover, [MediaPurpose::Logo]],
            ['slogo', 88, 88, VariantFit::Cover, [MediaPurpose::Logo]],
        ];

        DB::transaction(function () use ($variants): void {
            foreach ($variants as $order => [$name, $width, $height, $fit, $purposes]) {
                $variant = Variant::query()->updateOrCreate(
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

                $variant->purposes()->delete();

                foreach ($purposes as $purpose) {
                    $variant->purposes()->create(['purpose' => $purpose]);
                }
            }
        });
    }
}

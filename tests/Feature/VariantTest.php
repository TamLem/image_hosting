<?php

namespace Tests\Feature;

use App\Enums\MediaAssetStatus;
use App\Enums\MediaPurpose;
use App\Enums\VariantFit;
use App\Models\MediaAsset;
use App\Models\Variant;
use Database\Seeders\VariantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class VariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_legacy_variants_and_purpose_mappings(): void
    {
        $this->seed(VariantSeeder::class);

        $this->assertDatabaseCount('variants', 9);
        $this->assertDatabaseCount('variant_purposes', 14);
        $this->assertSame(
            ['pd', 'pdm', 'pdt', 'pt', 'public', 'scoverd', 'scoverm', 'scpt', 'slogo'],
            Variant::query()->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_variants_can_be_edited_for_future_uploads(): void
    {
        $this->seed(VariantSeeder::class);

        Variant::query()->where('name', 'pd')->firstOrFail()->update(['width' => 600]);

        $this->assertDatabaseHas('variants', ['name' => 'pd', 'width' => 600]);
    }

    public function test_invalid_variant_definitions_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        Variant::query()->create([
            'name' => '../source',
            'width' => 0,
            'height' => 100,
            'fit' => VariantFit::Cover,
            'crop_position' => 'center',
            'webp_quality' => 82,
            'jpeg_quality' => 85,
            'png_compression' => 6,
        ]);
    }

    public function test_asset_keeps_a_variant_snapshot_after_definitions_change(): void
    {
        $this->seed(VariantSeeder::class);
        $variant = Variant::query()->where('name', 'pd')->firstOrFail();
        $snapshot = [$variant->only(['name', 'width', 'height', 'fit'])];

        $asset = MediaAsset::query()->create([
            'owner_store_id' => 'store-1',
            'created_by_user_id' => 'user-1',
            'purpose' => MediaPurpose::Product,
            'variant_snapshot' => $snapshot,
            'status' => MediaAssetStatus::Pending,
        ]);

        $variant->update(['width' => 600]);

        $this->assertSame(400, $asset->refresh()->variant_snapshot[0]['width']);
    }

    public function test_media_asset_status_transitions_are_guarded(): void
    {
        $asset = MediaAsset::query()->create([
            'owner_store_id' => 'store-1',
            'created_by_user_id' => 'user-1',
            'purpose' => MediaPurpose::Product,
            'variant_snapshot' => [],
            'status' => MediaAssetStatus::Pending,
        ]);

        $asset->transitionTo(MediaAssetStatus::Uploading);
        $asset->transitionTo(MediaAssetStatus::Ready);
        $this->assertNotNull($asset->ready_at);

        $this->expectException(LogicException::class);
        $asset->transitionTo(MediaAssetStatus::Failed);
    }
}

<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssetVariantProcessor
{
    public function __construct(private ImageProcessor $processor) {}

    public function generate(MediaAsset $asset, string $variantName): MediaAssetVariant
    {
        $this->ensureGeneratable($asset);

        $variant = $this->variantDefinition($asset, $variantName);
        $bytes = $this->sourceBytes($asset);
        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));
        $publicPath = AssetStoragePath::publicVariant($asset->id, $variant['name']);

        try {
            $processed = $this->processor->process($bytes, $variant);
            $publicDisk->put($publicPath, $processed->bytes);

            $row = [
                'variant_name' => $variant['name'],
                'width' => $processed->width,
                'height' => $processed->height,
                'bytes' => strlen($processed->bytes),
                'checksum' => hash('sha256', $processed->bytes),
                'storage_path' => $publicPath,
                'public_url_path' => $publicDisk->url($publicPath),
            ];

            /** @var MediaAssetVariant $assetVariant */
            $assetVariant = $asset->variants()->updateOrCreate(
                ['variant_name' => $variant['name']],
                $row,
            );

            $asset->forceFill([
                'failure_code' => null,
                'failure_detail' => null,
            ])->save();

            if ($asset->status === MediaAssetStatus::Failed) {
                $asset->transitionTo(MediaAssetStatus::Ready);
            }

            return $assetVariant->refresh();
        } catch (ImageProcessingException $exception) {
            $publicDisk->delete($publicPath);
            $this->markFailed($asset, $exception);

            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        } catch (\Throwable $exception) {
            $publicDisk->delete($publicPath);
            $this->markFailed(
                $asset,
                new ImageProcessingException('processing_failed', 'The asset variant could not be generated.'),
            );

            throw $exception;
        } finally {
            Storage::disk(config('image_service.storage.temporary_disk'))
                ->deleteDirectory(AssetStoragePath::temporaryDirectory($asset->id));
        }
    }

    /**
     * @return list<MediaAssetVariant>
     */
    public function generateAll(MediaAsset $asset): array
    {
        $this->ensureGeneratable($asset);

        $variants = [];

        foreach ($asset->variant_snapshot as $variant) {
            $variants[] = $this->generate($asset->refresh(), (string) $variant['name']);
        }

        return $variants;
    }

    public function cachedOrGenerate(MediaAsset $asset, string $variantName): MediaAssetVariant
    {
        $cached = $asset->variants()
            ->where('variant_name', $variantName)
            ->first();

        if ($cached instanceof MediaAssetVariant
            && Storage::disk(config('image_service.storage.public_disk'))->exists($cached->storage_path)) {
            return $cached;
        }

        return $this->generate($asset, $variantName);
    }

    private function ensureGeneratable(MediaAsset $asset): void
    {
        if (! in_array($asset->status, [MediaAssetStatus::Ready, MediaAssetStatus::Failed], true)) {
            abort(Response::HTTP_CONFLICT, 'Asset is not ready for variant generation.');
        }

        if (! is_string($asset->source_storage_path) || $asset->source_storage_path === '') {
            abort(Response::HTTP_CONFLICT, 'Asset has no source to process.');
        }

        if (! Storage::disk(config('image_service.storage.public_disk'))->exists($asset->source_storage_path)) {
            abort(Response::HTTP_CONFLICT, 'Source file is missing.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function variantDefinition(MediaAsset $asset, string $variantName): array
    {
        foreach ($asset->variant_snapshot as $variant) {
            if (($variant['name'] ?? null) === $variantName) {
                return $variant;
            }
        }

        abort(Response::HTTP_NOT_FOUND, 'Variant is not defined for this asset.');
    }

    private function sourceBytes(MediaAsset $asset): string
    {
        return Storage::disk(config('image_service.storage.public_disk'))
            ->get((string) $asset->source_storage_path);
    }

    private function markFailed(MediaAsset $asset, ImageProcessingException $exception): void
    {
        $asset->failure_code = $exception->codeName;
        $asset->failure_detail = $exception->getMessage();

        if ($asset->status === MediaAssetStatus::Failed) {
            $asset->save();

            return;
        }

        if ($asset->status === MediaAssetStatus::Ready) {
            $asset->save();
        }
    }
}

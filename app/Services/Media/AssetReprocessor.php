<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssetReprocessor
{
    public function __construct(private ImageProcessor $processor) {}

    public function retry(MediaAsset $asset): MediaAsset
    {
        if ($asset->status !== MediaAssetStatus::Failed) {
            abort(Response::HTTP_CONFLICT, 'Only failed assets can be retried.');
        }

        if (! is_string($asset->source_storage_path) || $asset->source_storage_path === '') {
            abort(Response::HTTP_CONFLICT, 'Asset has no stored source to retry.');
        }

        $sourcesDisk = Storage::disk(config('image_service.storage.sources_disk'));

        if (! $sourcesDisk->exists($asset->source_storage_path)) {
            abort(Response::HTTP_CONFLICT, 'Stored source file is missing.');
        }

        $bytes = $sourcesDisk->get($asset->source_storage_path);

        try {
            $metadata = $this->processor->inspect($bytes);

            $asset->transitionTo(MediaAssetStatus::Pending);
            $asset->transitionTo(MediaAssetStatus::Uploading);

            Storage::disk(config('image_service.storage.public_disk'))
                ->deleteDirectory(AssetStoragePath::publicDirectory($asset->id));

            $variantRows = $this->writeOutputs($asset, $bytes, (bool) $metadata['transparent']);

            DB::transaction(function () use ($asset, $metadata, $variantRows): void {
                $asset->fill([
                    'detected_media_type' => $metadata['mime'],
                    'source_width' => $metadata['width'],
                    'source_height' => $metadata['height'],
                    'source_bytes' => $metadata['bytes'],
                    'source_checksum' => $metadata['checksum'],
                    'public_base_path' => AssetStoragePath::publicDirectory($asset->id),
                    'failure_code' => null,
                    'failure_detail' => null,
                ]);
                $asset->save();

                $asset->variants()->delete();

                foreach ($variantRows as $row) {
                    $asset->variants()->create($row);
                }
            });

            return $asset->transitionTo(MediaAssetStatus::Ready);
        } catch (ImageProcessingException $exception) {
            $this->cleanupPublicOutputs($asset);
            $this->markFailed($asset, $exception);

            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->cleanupPublicOutputs($asset);
            $this->markFailed(
                $asset,
                new ImageProcessingException('processing_failed', 'The asset could not be reprocessed.'),
            );

            throw $exception;
        } finally {
            Storage::disk(config('image_service.storage.temporary_disk'))
                ->deleteDirectory(AssetStoragePath::temporaryDirectory($asset->id));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function writeOutputs(MediaAsset $asset, string $bytes, bool $hasTransparency): array
    {
        $temporaryDisk = Storage::disk(config('image_service.storage.temporary_disk'));
        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));
        $rows = [];
        $fallbackFormat = $hasTransparency ? 'png' : 'jpg';

        foreach ($asset->variant_snapshot as $variant) {
            foreach (['webp', $fallbackFormat] as $format) {
                $processed = $this->processor->process($bytes, $variant, $format);
                $temporaryPath = AssetStoragePath::temporaryVariant($asset->id, $variant['name'], $format);
                $publicPath = AssetStoragePath::publicVariant($asset->id, $variant['name'], $format);

                $temporaryDisk->put($temporaryPath, $processed->bytes);
                $publicDisk->put($publicPath, $temporaryDisk->get($temporaryPath));

                $rows[] = [
                    'variant_name' => $variant['name'],
                    'format' => $format,
                    'width' => $processed->width,
                    'height' => $processed->height,
                    'bytes' => strlen($processed->bytes),
                    'checksum' => hash('sha256', $processed->bytes),
                    'storage_path' => $publicPath,
                    'public_url_path' => $publicDisk->url($publicPath),
                ];
            }
        }

        return $rows;
    }

    private function cleanupPublicOutputs(MediaAsset $asset): void
    {
        Storage::disk(config('image_service.storage.public_disk'))
            ->deleteDirectory(AssetStoragePath::publicDirectory($asset->id));
    }

    private function markFailed(MediaAsset $asset, ImageProcessingException $exception): void
    {
        if (! in_array($asset->status, [MediaAssetStatus::Pending, MediaAssetStatus::Uploading], true)) {
            return;
        }

        $asset->failure_code = $exception->codeName;
        $asset->failure_detail = $exception->getMessage();
        $asset->transitionTo(MediaAssetStatus::Failed);
    }
}

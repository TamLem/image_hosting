<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssetVariantProcessor
{
    public function __construct(private ImageProcessor $processor) {}

    public function process(MediaAsset $asset): MediaAsset
    {
        if (! in_array($asset->status, [MediaAssetStatus::Uploaded, MediaAssetStatus::Failed], true)) {
            abort(Response::HTTP_CONFLICT, 'Asset is not ready for variant processing.');
        }

        if (! is_string($asset->source_storage_path) || $asset->source_storage_path === '') {
            abort(Response::HTTP_CONFLICT, 'Asset has no canonical source to process.');
        }

        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));

        if (! $publicDisk->exists($asset->source_storage_path)) {
            abort(Response::HTTP_CONFLICT, 'Canonical source file is missing.');
        }

        $bytes = $publicDisk->get($asset->source_storage_path);

        try {
            $asset->transitionTo(MediaAssetStatus::Processing);
            $this->cleanupVariantFiles($asset);

            $variantRows = $this->writeOutputs($asset, $bytes);

            DB::transaction(function () use ($asset, $variantRows): void {
                $asset->fill([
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
            $this->cleanupVariantFiles($asset);
            $this->markFailed($asset, $exception);

            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->cleanupVariantFiles($asset);
            $this->markFailed(
                $asset,
                new ImageProcessingException('processing_failed', 'The asset could not be processed.'),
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
    private function writeOutputs(MediaAsset $asset, string $bytes): array
    {
        $temporaryDisk = Storage::disk(config('image_service.storage.temporary_disk'));
        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));
        $rows = [];

        foreach ($asset->variant_snapshot as $variant) {
            $processed = $this->processor->process($bytes, $variant, 'webp');
            $temporaryPath = AssetStoragePath::temporaryVariant($asset->id, $variant['name'], 'webp');
            $publicPath = AssetStoragePath::publicVariant($asset->id, $variant['name'], 'webp');

            $temporaryDisk->put($temporaryPath, $processed->bytes);
            $publicDisk->put($publicPath, $temporaryDisk->get($temporaryPath));

            $rows[] = [
                'variant_name' => $variant['name'],
                'format' => 'webp',
                'width' => $processed->width,
                'height' => $processed->height,
                'bytes' => strlen($processed->bytes),
                'checksum' => hash('sha256', $processed->bytes),
                'storage_path' => $publicPath,
                'public_url_path' => $publicDisk->url($publicPath),
            ];
        }

        return $rows;
    }

    private function cleanupVariantFiles(MediaAsset $asset): void
    {
        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));
        $originalPath = AssetStoragePath::publicOriginal($asset->id);

        foreach ($publicDisk->files(AssetStoragePath::publicDirectory($asset->id)) as $path) {
            if ($path !== $originalPath) {
                $publicDisk->delete($path);
            }
        }
    }

    private function markFailed(MediaAsset $asset, ImageProcessingException $exception): void
    {
        if (! in_array($asset->status, [MediaAssetStatus::Uploaded, MediaAssetStatus::Processing], true)) {
            return;
        }

        $asset->failure_code = $exception->codeName;
        $asset->failure_detail = $exception->getMessage();
        $asset->transitionTo(MediaAssetStatus::Failed);
    }
}

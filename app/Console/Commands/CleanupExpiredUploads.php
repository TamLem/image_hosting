<?php

namespace App\Console\Commands;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Services\Media\AssetStoragePath;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredUploads extends Command
{
    protected $signature = 'image-service:cleanup-uploads
        {--dry-run : Report cleanup candidates without changing metadata or files}
        {--abandoned-uploading-minutes=30 : Mark uploading assets failed after this many minutes without update}';

    protected $description = 'Fail expired or abandoned uploads and remove temporary or partial files';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $abandonedUploadingMinutes = max(1, (int) $this->option('abandoned-uploading-minutes'));

        $expiredPendingAssets = $this->expiredPendingAssets();
        $abandonedUploadingAssets = $this->abandonedUploadingAssets($abandonedUploadingMinutes);

        $expiredPendingCount = $expiredPendingAssets->count();
        $abandonedUploadingCount = $abandonedUploadingAssets->count();

        if ($dryRun) {
            $this->components->twoColumnDetail('Expired pending uploads', (string) $expiredPendingCount);
            $this->components->twoColumnDetail('Abandoned uploading assets', (string) $abandonedUploadingCount);
            $this->info('Dry run only. No metadata or files were changed.');

            return self::SUCCESS;
        }

        foreach ($expiredPendingAssets as $asset) {
            $this->failAsset($asset, 'upload_expired', 'Upload intent expired before content was received.');
        }

        foreach ($abandonedUploadingAssets as $asset) {
            $this->failAsset($asset, 'upload_abandoned', 'Upload processing was abandoned before completion.');
        }

        $this->components->twoColumnDetail('Expired pending uploads failed', (string) $expiredPendingCount);
        $this->components->twoColumnDetail('Abandoned uploading assets failed', (string) $abandonedUploadingCount);

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, MediaAsset>
     */
    private function expiredPendingAssets(): Collection
    {
        return MediaAsset::query()
            ->where('status', MediaAssetStatus::Pending->value)
            ->whereHas('uploadIntent', function ($query): void {
                $query
                    ->whereNull('used_at')
                    ->where('expires_at', '<', now());
            })
            ->with('uploadIntent')
            ->get();
    }

    /**
     * @return Collection<int, MediaAsset>
     */
    private function abandonedUploadingAssets(int $abandonedUploadingMinutes): Collection
    {
        return MediaAsset::query()
            ->where('status', MediaAssetStatus::Uploading->value)
            ->where('updated_at', '<', now()->subMinutes($abandonedUploadingMinutes))
            ->get();
    }

    private function failAsset(MediaAsset $asset, string $code, string $detail): void
    {
        $failed = DB::transaction(function () use ($asset, $code, $detail): bool {
            $asset->refresh();

            if (! in_array($asset->status, [MediaAssetStatus::Pending, MediaAssetStatus::Uploading], true)) {
                return false;
            }

            $asset->failure_code = $code;
            $asset->failure_detail = $detail;
            $asset->transitionTo(MediaAssetStatus::Failed);

            return true;
        });

        if ($failed) {
            $this->cleanupFiles($asset);
        }
    }

    private function cleanupFiles(MediaAsset $asset): void
    {
        Storage::disk(config('image_service.storage.temporary_disk'))
            ->deleteDirectory(AssetStoragePath::temporaryDirectory($asset->id));

        Storage::disk(config('image_service.storage.sources_disk'))
            ->delete(AssetStoragePath::privateSource($asset->id));

        Storage::disk(config('image_service.storage.public_disk'))
            ->deleteDirectory(AssetStoragePath::publicDirectory($asset->id));
    }
}

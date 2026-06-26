<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaAssetStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\UploadAuthorization;
use App\Services\Media\UploadIngestor;
use App\Services\Media\VariantRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class UploadController extends Controller
{
    public function __construct(
        private readonly UploadAuthorization $authorization,
        private readonly UploadIngestor $ingestor,
        private readonly VariantRegistry $variants,
    ) {}

    public function create(): View
    {
        return view('admin.uploads.create', [
            'maximumUploadKib' => config('image_service.limits.maximum_upload_kib'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'owner_user_id' => ['required', 'string', 'max:100'],
            'image' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.config('image_service.limits.maximum_upload_kib'),
            ],
        ]);

        $snapshot = $this->variants->snapshot();

        if ($snapshot === []) {
            throw ValidationException::withMessages([
                'image' => 'No enabled variants are configured.',
            ]);
        }

        $uploadedFile = $request->file('image');
        $token = $this->authorization->generateToken();

        $asset = DB::transaction(function () use ($validated, $snapshot, $uploadedFile, $token): MediaAsset {
            $asset = MediaAsset::query()->create([
                'owner_user_id' => $validated['owner_user_id'],
                'variant_snapshot' => $snapshot,
                'status' => MediaAssetStatus::Pending,
                'original_filename' => $uploadedFile->getClientOriginalName(),
            ]);

            MediaUploadIntent::query()->create([
                'asset_id' => $asset->id,
                'owner_user_id' => $validated['owner_user_id'],
                'service_client_id' => 'admin-ui',
                'idempotency_key' => 'admin:'.$asset->id,
                'variant_snapshot' => $snapshot,
                'upload_token_hash' => $this->authorization->hashToken($token),
                'declared_filename' => $uploadedFile->getClientOriginalName(),
                'declared_media_type' => $uploadedFile->getMimeType(),
                'declared_bytes' => $uploadedFile->getSize(),
                'expires_at' => now()->addMinutes(config('image_service.upload_token_ttl_minutes')),
            ]);

            return $asset;
        });

        $stream = fopen($uploadedFile->getRealPath(), 'rb');

        if (! is_resource($stream)) {
            throw ValidationException::withMessages([
                'image' => 'The uploaded file could not be read.',
            ]);
        }

        try {
            $this->ingestor->ingestStream($asset, $stream, 'Bearer '.$token);
        } finally {
            fclose($stream);
        }

        return redirect()
            ->route('admin.assets.show', $asset)
            ->with('status', 'Asset uploaded and processed.');
    }
}

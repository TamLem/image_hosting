<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaAssetStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\UploadAuthorization;
use App\Services\Media\VariantRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class UploadController extends Controller
{
    public function __construct(
        private readonly UploadAuthorization $authorization,
        private readonly VariantRegistry $variants,
    ) {}

    public function create(): View
    {
        return view('admin.uploads.create', [
            'maximumUploadKib' => config('image_service.limits.maximum_upload_kib'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_user_id' => ['required', 'string', 'max:100'],
            'declared_filename' => ['required', 'string', 'max:255'],
            'declared_media_type' => [
                'required',
                'string',
                'max:100',
                'in:image/jpeg,image/png,image/webp',
            ],
            'declared_bytes' => [
                'required',
                'integer',
                'min:1',
                'max:'.(config('image_service.limits.maximum_upload_kib') * 1024),
            ],
        ]);

        $snapshot = $this->variants->snapshot();

        if ($snapshot === []) {
            throw ValidationException::withMessages([
                'image' => 'No enabled variants are configured.',
            ]);
        }

        $token = $this->authorization->generateToken();

        $asset = DB::transaction(function () use ($validated, $snapshot, $token): MediaAsset {
            $asset = MediaAsset::query()->create([
                'owner_user_id' => $validated['owner_user_id'],
                'variant_snapshot' => $snapshot,
                'status' => MediaAssetStatus::Pending,
                'original_filename' => $validated['declared_filename'],
            ]);

            MediaUploadIntent::query()->create([
                'asset_id' => $asset->id,
                'owner_user_id' => $validated['owner_user_id'],
                'service_client_id' => 'admin-ui',
                'idempotency_key' => 'admin:'.$asset->id,
                'variant_snapshot' => $snapshot,
                'upload_token_hash' => $this->authorization->hashToken($token),
                'declared_filename' => $validated['declared_filename'],
                'declared_media_type' => $validated['declared_media_type'],
                'declared_bytes' => $validated['declared_bytes'],
                'expires_at' => now()->addMinutes(config('image_service.upload_token_ttl_minutes')),
            ]);

            return $asset;
        });

        return response()->json([
            'assetId' => $asset->id,
            'uploadUrl' => route('media.uploads.content', ['asset' => $asset->id]),
            'uploadToken' => $token,
            'showUrl' => route('admin.assets.show', $asset),
        ], Response::HTTP_CREATED);
    }
}

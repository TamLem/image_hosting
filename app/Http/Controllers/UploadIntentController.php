<?php

namespace App\Http\Controllers;

use App\Enums\MediaAssetStatus;
use App\Enums\MediaPurpose;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use App\Services\Media\AssetReference;
use App\Services\Media\UploadAuthorization;
use App\Services\Media\VariantRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class UploadIntentController extends Controller
{
    public function __construct(
        private readonly UploadAuthorization $authorization,
        private readonly VariantRegistry $variants,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = validator(
            [
                ...$request->all(),
                'idempotency_key' => $request->header('Idempotency-Key'),
            ],
            [
                'owner_store_id' => ['required', 'string', 'max:100'],
                'created_by_user_id' => ['required', 'string', 'max:100'],
                'purpose' => ['required', Rule::enum(MediaPurpose::class)],
                'idempotency_key' => ['required', 'string', 'max:160', 'regex:/^[A-Za-z0-9._:-]+$/'],
                'declared_filename' => ['nullable', 'string', 'max:255'],
                'declared_media_type' => ['nullable', 'string', 'max:100'],
                'declared_bytes' => [
                    'nullable',
                    'integer',
                    'min:1',
                    'max:'.(config('image_service.limits.maximum_upload_kib') * 1024),
                ],
            ],
        )->validate();

        $purpose = MediaPurpose::from($validated['purpose']);
        $serviceClientId = (string) $request->attributes->get('service_client_id', 'ecommerce');

        if ($existing = $this->findExistingIntent($serviceClientId, $validated['idempotency_key'])) {
            $this->ensureIdempotentPayloadMatches($existing, $validated);

            return $this->intentResponse($existing, null, Response::HTTP_OK);
        }

        $variantSnapshot = $this->variants->snapshotForPurpose($purpose);

        if ($variantSnapshot === []) {
            throw ValidationException::withMessages([
                'purpose' => 'No enabled variants are configured for this purpose.',
            ]);
        }

        $uploadToken = $this->authorization->generateToken();
        $expiresAt = now()->addMinutes(config('image_service.upload_token_ttl_minutes'));

        $intent = DB::transaction(function () use (
            $validated,
            $purpose,
            $serviceClientId,
            $variantSnapshot,
            $uploadToken,
            $expiresAt,
        ): MediaUploadIntent {
            $asset = MediaAsset::query()->create([
                'owner_store_id' => $validated['owner_store_id'],
                'created_by_user_id' => $validated['created_by_user_id'],
                'purpose' => $purpose,
                'variant_snapshot' => $variantSnapshot,
                'status' => MediaAssetStatus::Pending,
                'original_filename' => $validated['declared_filename'] ?? null,
            ]);

            return MediaUploadIntent::query()->create([
                'asset_id' => $asset->id,
                'owner_store_id' => $validated['owner_store_id'],
                'created_by_user_id' => $validated['created_by_user_id'],
                'service_client_id' => $serviceClientId,
                'idempotency_key' => $validated['idempotency_key'],
                'purpose' => $purpose,
                'variant_snapshot' => $variantSnapshot,
                'upload_token_hash' => $this->authorization->hashToken($uploadToken),
                'declared_filename' => $validated['declared_filename'] ?? null,
                'declared_media_type' => $validated['declared_media_type'] ?? null,
                'declared_bytes' => $validated['declared_bytes'] ?? null,
                'expires_at' => $expiresAt,
            ])->load('asset');
        });

        return $this->intentResponse($intent, $uploadToken, Response::HTTP_CREATED);
    }

    private function findExistingIntent(string $serviceClientId, string $idempotencyKey): ?MediaUploadIntent
    {
        return MediaUploadIntent::query()
            ->where('service_client_id', $serviceClientId)
            ->where('idempotency_key', $idempotencyKey)
            ->with('asset')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function ensureIdempotentPayloadMatches(MediaUploadIntent $intent, array $validated): void
    {
        $expected = [
            'owner_store_id' => $intent->owner_store_id,
            'created_by_user_id' => $intent->created_by_user_id,
            'purpose' => $intent->purpose->value,
            'declared_filename' => $intent->declared_filename,
            'declared_media_type' => $intent->declared_media_type,
            'declared_bytes' => $intent->declared_bytes,
        ];

        $actual = [
            'owner_store_id' => $validated['owner_store_id'],
            'created_by_user_id' => $validated['created_by_user_id'],
            'purpose' => $validated['purpose'],
            'declared_filename' => $validated['declared_filename'] ?? null,
            'declared_media_type' => $validated['declared_media_type'] ?? null,
            'declared_bytes' => $validated['declared_bytes'] ?? null,
        ];

        if ($expected !== $actual) {
            abort(Response::HTTP_CONFLICT, 'Idempotency key was already used with different request data.');
        }
    }

    private function intentResponse(MediaUploadIntent $intent, ?string $uploadToken, int $status): JsonResponse
    {
        $asset = $intent->asset;

        return response()->json([
            'assetId' => $asset->id,
            'assetReference' => AssetReference::image($asset->id)->canonical(),
            'status' => $asset->status->value,
            'purpose' => $asset->purpose->value,
            'upload' => [
                'url' => route('media.uploads.content', ['asset' => $asset->id]),
                'method' => 'PUT',
                'token' => $uploadToken,
                'expiresAt' => $intent->expires_at->toJSON(),
            ],
            'variants' => $intent->variant_snapshot,
        ], $status);
    }
}

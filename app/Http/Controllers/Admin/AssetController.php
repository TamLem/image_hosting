<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaAssetStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\Media\AssetRepresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class AssetController extends Controller
{
    public function __construct(private readonly AssetRepresentation $assets) {}

    public function index(Request $request): View
    {
        $validated = validator($request->query(), [
            'owner_user_id' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(MediaAssetStatus::class)],
            'view' => ['nullable', Rule::in(['table', 'gallery'])],
        ])->validate();

        $query = MediaAsset::query()
            ->with('variants')
            ->latest();

        if (($validated['owner_user_id'] ?? null) !== null) {
            $query->where('owner_user_id', $validated['owner_user_id']);
        }

        if (($validated['status'] ?? null) !== null) {
            $query->where('status', $validated['status']);
        }

        return view('admin.assets.index', [
            'assets' => $query->paginate(25)->withQueryString(),
            'filters' => $validated,
            'statuses' => MediaAssetStatus::cases(),
            'viewMode' => $validated['view'] ?? 'table',
        ]);
    }

    public function show(MediaAsset $asset): View
    {
        $asset->load('variants');

        return view('admin.assets.show', [
            'asset' => $asset,
            'representation' => $this->assets->toArray($asset),
        ]);
    }

    public function destroy(MediaAsset $asset): RedirectResponse
    {
        if ($asset->status === MediaAssetStatus::Uploading) {
            abort(Response::HTTP_CONFLICT, 'Asset is currently being processed.');
        }

        if ($asset->status !== MediaAssetStatus::Deleted) {
            $asset->transitionTo(MediaAssetStatus::Deleted);
        }

        return redirect()
            ->route('admin.assets.show', $asset)
            ->with('status', 'Asset marked deleted.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaAssetStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\Variant;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $statusCounts = MediaAsset::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('admin.dashboard', [
            'totalAssets' => MediaAsset::query()->count(),
            'statusCounts' => collect(MediaAssetStatus::cases())
                ->mapWithKeys(fn (MediaAssetStatus $status): array => [
                    $status->value => (int) ($statusCounts[$status->value] ?? 0),
                ]),
            'variantCount' => Variant::query()->count(),
            'enabledVariantCount' => Variant::query()->where('enabled', true)->count(),
            'recentAssets' => MediaAsset::query()
                ->with('variants')
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }
}

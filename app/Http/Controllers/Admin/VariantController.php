<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VariantFit;
use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use App\Models\Variant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class VariantController extends Controller
{
    public function index(): View
    {
        return view('admin.variants.index', [
            'variants' => Variant::query()
                ->orderBy('display_order')
                ->orderBy('name')
                ->paginate(50),
        ]);
    }

    public function create(): View
    {
        return view('admin.variants.create', [
            'variant' => new Variant([
                'fit' => VariantFit::Cover,
                'crop_position' => 'center',
                'allow_upscale' => false,
                'webp_quality' => 82,
                'preserve_transparency' => true,
                'display_order' => 0,
                'enabled' => true,
            ]),
            'fits' => VariantFit::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $variant = Variant::query()->create($this->validated($request));

        return redirect()
            ->route('admin.variants.edit', $variant)
            ->with('status', 'Variant created.');
    }

    public function edit(Variant $variant): View
    {
        return view('admin.variants.edit', [
            'variant' => $variant,
            'fits' => VariantFit::cases(),
        ]);
    }

    public function update(Request $request, Variant $variant): RedirectResponse
    {
        $variant->update($this->validated($request, $variant));

        return redirect()
            ->route('admin.variants.edit', $variant)
            ->with('status', 'Variant updated.');
    }

    public function retire(Variant $variant): RedirectResponse
    {
        $variant->forceFill([
            'enabled' => false,
            'retired_at' => now(),
        ])->save();

        return redirect()
            ->route('admin.variants.index')
            ->with('status', 'Variant retired.');
    }

    public function restore(Variant $variant): RedirectResponse
    {
        $variant->forceFill([
            'retired_at' => null,
        ])->save();

        return redirect()
            ->route('admin.variants.index')
            ->with('status', 'Variant restored. Enable it when it should be used for future uploads.');
    }

    public function destroy(Variant $variant): RedirectResponse
    {
        if ($this->isReferenced($variant)) {
            abort(Response::HTTP_CONFLICT, 'Variant is referenced by existing assets. Retire it instead.');
        }

        $variant->delete();

        return redirect()
            ->route('admin.variants.index')
            ->with('status', 'Variant deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Variant $variant = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('variants', 'name')->ignore($variant),
            ],
            'width' => ['required', 'integer', 'between:1,10000'],
            'height' => ['required', 'integer', 'between:1,10000'],
            'fit' => ['required', Rule::enum(VariantFit::class)],
            'crop_position' => ['required', 'in:center'],
            'allow_upscale' => ['nullable', 'boolean'],
            'webp_quality' => ['required', 'integer', 'between:1,100'],
            'preserve_transparency' => ['nullable', 'boolean'],
            'display_order' => ['required', 'integer', 'min:0'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        return [
            ...$validated,
            'allow_upscale' => $request->boolean('allow_upscale'),
            'preserve_transparency' => $request->boolean('preserve_transparency'),
            'enabled' => $request->boolean('enabled'),
        ];
    }

    private function isReferenced(Variant $variant): bool
    {
        if (MediaAssetVariant::query()->where('variant_name', $variant->name)->exists()) {
            return true;
        }

        return MediaAsset::query()
            ->get(['variant_snapshot'])
            ->contains(function (MediaAsset $asset) use ($variant): bool {
                return collect($asset->variant_snapshot)
                    ->contains(fn (mixed $snapshot): bool => is_array($snapshot)
                        && ($snapshot['name'] ?? null) === $variant->name);
            });
    }
}

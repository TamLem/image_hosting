<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VariantFit;
use App\Http\Controllers\Controller;
use App\Models\Variant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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
                'jpeg_quality' => 85,
                'png_compression' => 6,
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
            'jpeg_quality' => ['required', 'integer', 'between:1,100'],
            'png_compression' => ['required', 'integer', 'between:0,9'],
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
}

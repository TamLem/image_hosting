@csrf
@isset($method)
    @method($method)
@endisset

<div class="grid">
    <div class="field">
        <label for="name">Name</label>
        <input id="name" name="name" value="{{ old('name', $variant->name) }}" required>
    </div>
    <div class="field">
        <label for="width">Width</label>
        <input id="width" type="number" min="1" max="10000" name="width" value="{{ old('width', $variant->width) }}" required>
    </div>
    <div class="field">
        <label for="height">Height</label>
        <input id="height" type="number" min="1" max="10000" name="height" value="{{ old('height', $variant->height) }}" required>
    </div>
    <div class="field">
        <label for="fit">Fit</label>
        <select id="fit" name="fit" required>
            @foreach ($fits as $fit)
                <option value="{{ $fit->value }}" @selected(old('fit', $variant->fit?->value) === $fit->value)>{{ $fit->value }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="crop_position">Crop position</label>
        <select id="crop_position" name="crop_position">
            <option value="center" @selected(old('crop_position', $variant->crop_position) === 'center')>center</option>
        </select>
    </div>
    <div class="field">
        <label for="display_order">Display order</label>
        <input id="display_order" type="number" min="0" name="display_order" value="{{ old('display_order', $variant->display_order) }}" required>
    </div>
    <div class="field">
        <label for="webp_quality">WebP quality</label>
        <input id="webp_quality" type="number" min="1" max="100" name="webp_quality" value="{{ old('webp_quality', $variant->webp_quality) }}" required>
    </div>
    <div class="field">
        <label for="jpeg_quality">JPEG quality</label>
        <input id="jpeg_quality" type="number" min="1" max="100" name="jpeg_quality" value="{{ old('jpeg_quality', $variant->jpeg_quality) }}" required>
    </div>
    <div class="field">
        <label for="png_compression">PNG compression</label>
        <input id="png_compression" type="number" min="0" max="9" name="png_compression" value="{{ old('png_compression', $variant->png_compression) }}" required>
    </div>
</div>

<div class="field checkbox">
    <input id="allow_upscale" type="checkbox" name="allow_upscale" value="1" @checked(old('allow_upscale', $variant->allow_upscale))>
    <label for="allow_upscale">Allow upscale</label>
</div>
<div class="field checkbox">
    <input id="preserve_transparency" type="checkbox" name="preserve_transparency" value="1" @checked(old('preserve_transparency', $variant->preserve_transparency))>
    <label for="preserve_transparency">Preserve transparency</label>
</div>
<div class="field checkbox">
    <input id="enabled" type="checkbox" name="enabled" value="1" @checked(old('enabled', $variant->enabled))>
    <label for="enabled">Enabled for future upload intents</label>
</div>

<button type="submit">{{ $submitLabel }}</button>

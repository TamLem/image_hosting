<div class="gallery">
    @forelse ($assets as $asset)
        @php
            $thumbnail = $asset->variants->firstWhere('variant_name', 'pdt')
                ?? $asset->variants->firstWhere('format', 'webp')
                ?? $asset->variants->first();
            $previewUrl = $thumbnail?->public_url_path ?? $asset->sourcePublicUrl();
        @endphp
        <a class="gallery-card" href="{{ route('admin.assets.show', $asset) }}">
            <div class="gallery-thumb">
                @if ($previewUrl)
                    <img src="{{ $previewUrl }}" alt="Asset {{ $asset->id }}">
                @else
                    <span class="muted">No preview</span>
                @endif
            </div>
            <div class="gallery-meta">
                <div class="mono">{{ $asset->id }}</div>
                <div class="muted">Owner: {{ $asset->owner_user_id }}</div>
                <span class="badge">{{ $asset->status->value }}</span>
            </div>
        </a>
    @empty
        <div class="panel muted">No assets found.</div>
    @endforelse
</div>

@extends('admin.layout', ['title' => 'Asset '.$asset->id])

@section('content')
    <div class="actions" style="justify-content: space-between;">
        <h1>Asset</h1>
        <a class="button secondary" href="{{ route('admin.assets.index') }}">Back to assets</a>
    </div>

    <div class="panel">
        <div class="grid">
            <div>
                <div class="muted">ID</div>
                <div class="mono">{{ $asset->id }}</div>
            </div>
            <div>
                <div class="muted">Reference</div>
                <div class="mono">{{ $representation['assetReference'] }}</div>
            </div>
            <div>
                <div class="muted">Owner user</div>
                <div class="mono">{{ $asset->owner_user_id }}</div>
            </div>
            <div>
                <div class="muted">Status</div>
                <span class="badge">{{ $asset->status->value }}</span>
            </div>
        </div>
    </div>

    <div class="panel">
        <h2>Actions</h2>
        <div class="actions">
            @if ($asset->status->value === 'failed')
                <form method="post" action="{{ route('admin.assets.retry', $asset) }}" onsubmit="return confirm('Retry processing this failed asset from its stored source?');">
                    @csrf
                    <button type="submit">Retry all variants</button>
                </form>
            @endif

            @if (in_array($asset->status->value, ['ready', 'failed'], true) && $representation['variantSnapshot'] !== [])
                <form method="post" action="{{ route('admin.assets.variants.generate-all', $asset) }}" onsubmit="return confirm('Generate or refresh all variants for this asset?');">
                    @csrf
                    <button type="submit">Generate all variants</button>
                </form>
            @endif

            @if ($asset->status->value === 'deleted')
                <form method="post" action="{{ route('admin.assets.restore', $asset) }}" onsubmit="return confirm('Restore this asset metadata? Generated files may still be cached publicly.');">
                    @csrf
                    <button type="submit">Restore</button>
                </form>
            @else
                <form method="post" action="{{ route('admin.assets.destroy', $asset) }}" onsubmit="return confirm('Mark this asset deleted? Generated files are kept for now.');">
                    @csrf
                    @method('DELETE')
                    <button class="danger" type="submit">Mark deleted</button>
                </form>
            @endif
        </div>
    </div>

    <div class="panel">
        <h2>Source</h2>
        @if ($representation['source']['url'])
            <p>
                <img src="{{ $representation['source']['url'] }}" alt="Source preview for asset {{ $asset->id }}" style="max-width: 240px; max-height: 240px; object-fit: contain; border: 1px solid #dde1e6; border-radius: 8px;">
            </p>
        @endif
        <table>
            <tbody>
            <tr><th>Original filename</th><td>{{ $asset->original_filename ?? '—' }}</td></tr>
            <tr><th>Media type</th><td>{{ $asset->detected_media_type ?? '—' }}</td></tr>
            <tr><th>Dimensions</th><td>{{ $asset->source_width && $asset->source_height ? $asset->source_width.'×'.$asset->source_height : '—' }}</td></tr>
            <tr><th>Size</th><td><x-admin.bytes :bytes="$asset->source_bytes" /></td></tr>
            <tr><th>Checksum</th><td class="mono">{{ $asset->source_checksum ?? '—' }}</td></tr>
            <tr>
                <th>Source WebP</th>
                <td>
                    @if ($representation['source']['url'])
                        <a class="mono" href="{{ $representation['source']['url'] }}" target="_blank" rel="noreferrer">{{ $representation['source']['url'] }}</a>
                    @else
                        —
                    @endif
                </td>
            </tr>
            <tr><th>Failure</th><td>{{ $asset->failure_code ? $asset->failure_code.': '.$asset->failure_detail : '—' }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Variants</h2>
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Dimensions</th>
                <th>Size</th>
                <th>Cache</th>
                <th>URL</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($representation['variants'] as $variant)
                <tr>
                    <td>{{ $variant['name'] }}</td>
                    <td>{{ $variant['width'] }}×{{ $variant['height'] }}</td>
                    <td><x-admin.bytes :bytes="$variant['bytes']" /></td>
                    <td>
                        @if ($variant['cached'])
                            <span class="badge">cached</span>
                        @else
                            <span class="badge">not cached</span>
                        @endif
                    </td>
                    <td><a class="mono" href="{{ $variant['url'] }}" target="_blank" rel="noreferrer">{{ $variant['url'] }}</a></td>
                    <td>
                        @if (in_array($asset->status->value, ['ready', 'failed'], true))
                            <form method="post" action="{{ route('admin.assets.variants.generate', [$asset, $variant['name']]) }}">
                                @csrf
                                <button type="submit">Generate</button>
                            </form>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No variants were snapshotted for this asset.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <details>
            <summary>Variant snapshot used for this asset</summary>
            <p class="muted">Stored at upload time so later variant edits do not change existing assets.</p>
            <pre>{{ json_encode($representation['variantSnapshot'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </details>
    </div>
@endsection

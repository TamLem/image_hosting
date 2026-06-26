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
        <h2>Source</h2>
        <table>
            <tbody>
            <tr><th>Original filename</th><td>{{ $asset->original_filename ?? '—' }}</td></tr>
            <tr><th>Media type</th><td>{{ $asset->detected_media_type ?? '—' }}</td></tr>
            <tr><th>Dimensions</th><td>{{ $asset->source_width && $asset->source_height ? $asset->source_width.'×'.$asset->source_height : '—' }}</td></tr>
            <tr><th>Bytes</th><td>{{ $asset->source_bytes ? number_format((int) $asset->source_bytes) : '—' }}</td></tr>
            <tr><th>Checksum</th><td class="mono">{{ $asset->source_checksum ?? '—' }}</td></tr>
            <tr><th>Failure</th><td>{{ $asset->failure_code ? $asset->failure_code.': '.$asset->failure_detail : '—' }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Generated variants</h2>
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Format</th>
                <th>Dimensions</th>
                <th>Bytes</th>
                <th>URL</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($representation['variants'] as $variant)
                <tr>
                    <td>{{ $variant['name'] }}</td>
                    <td>{{ $variant['format'] }}</td>
                    <td>{{ $variant['width'] }}×{{ $variant['height'] }}</td>
                    <td>{{ number_format((int) $variant['bytes']) }}</td>
                    <td><a class="mono" href="{{ $variant['url'] }}" target="_blank" rel="noreferrer">{{ $variant['url'] }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No generated variants.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Variant snapshot</h2>
        <pre>{{ json_encode($representation['variantSnapshot'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
    </div>

    <div class="panel">
        <h2>Actions</h2>
        <div class="actions">
            @if ($asset->status->value === 'failed')
                <form method="post" action="{{ route('admin.assets.retry', $asset) }}" onsubmit="return confirm('Retry processing this failed asset from its stored source?');">
                    @csrf
                    <button type="submit">Retry processing</button>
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
@endsection

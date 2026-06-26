<table>
    <thead>
    <tr>
        <th>Asset</th>
        <th>Owner user</th>
        <th>Status</th>
        <th>Source</th>
        <th>Created</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($assets as $asset)
        <tr>
            <td>
                <a class="mono" href="{{ route('admin.assets.show', $asset) }}">{{ $asset->id }}</a><br>
                <span class="mono">img:{{ $asset->id }}</span>
            </td>
            <td class="mono">{{ $asset->owner_user_id }}</td>
            <td><span class="badge">{{ $asset->status->value }}</span></td>
            <td>
                {{ $asset->detected_media_type ?? 'not processed' }}
                @if ($asset->source_width && $asset->source_height)
                    <br><span class="muted">{{ $asset->source_width }}×{{ $asset->source_height }}, {{ number_format((int) $asset->source_bytes) }} bytes</span>
                @endif
            </td>
            <td>{{ $asset->created_at?->format('Y-m-d H:i') }}</td>
        </tr>
    @empty
        <tr>
            <td colspan="5" class="muted">No assets found.</td>
        </tr>
    @endforelse
    </tbody>
</table>

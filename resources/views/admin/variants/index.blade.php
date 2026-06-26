@extends('admin.layout', ['title' => 'Variants'])

@section('content')
    <div class="actions" style="justify-content: space-between;">
        <h1>Variants</h1>
        <a class="button" href="{{ route('admin.variants.create') }}">Create variant</a>
    </div>

    <table>
        <thead>
        <tr>
            <th>Name</th>
            <th>Size</th>
            <th>Fit</th>
            <th>Quality</th>
            <th>Order</th>
            <th>Enabled</th>
            <th>Retired</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($variants as $variant)
            <tr>
                <td class="mono">{{ $variant->name }}</td>
                <td>{{ $variant->width }}×{{ $variant->height }}</td>
                <td>{{ $variant->fit->value }}</td>
                <td>WebP {{ $variant->webp_quality }}</td>
                <td>{{ $variant->display_order }}</td>
                <td>{{ $variant->enabled ? 'yes' : 'no' }}</td>
                <td>{{ $variant->retired_at?->format('Y-m-d H:i') ?? 'no' }}</td>
                <td>
                    <div class="actions">
                        <a href="{{ route('admin.variants.edit', $variant) }}">Edit</a>
                        @if ($variant->retired_at)
                            <form method="post" action="{{ route('admin.variants.restore', $variant) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit">Restore</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('admin.variants.retire', $variant) }}" onsubmit="return confirm('Retire this variant for future uploads?');">
                                @csrf
                                @method('PATCH')
                                <button type="submit">Retire</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('admin.variants.destroy', $variant) }}" onsubmit="return confirm('Delete this unused variant? Referenced variants cannot be deleted.');">
                            @csrf
                            @method('DELETE')
                            <button class="danger" type="submit">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">No variants configured.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="pagination">
        {{ $variants->links() }}
    </div>
@endsection

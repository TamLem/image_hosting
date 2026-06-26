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
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($variants as $variant)
            <tr>
                <td class="mono">{{ $variant->name }}</td>
                <td>{{ $variant->width }}×{{ $variant->height }}</td>
                <td>{{ $variant->fit->value }}</td>
                <td>WebP {{ $variant->webp_quality }} / JPEG {{ $variant->jpeg_quality }} / PNG {{ $variant->png_compression }}</td>
                <td>{{ $variant->display_order }}</td>
                <td>{{ $variant->enabled ? 'yes' : 'no' }}</td>
                <td><a href="{{ route('admin.variants.edit', $variant) }}">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">No variants configured.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="pagination">
        {{ $variants->links() }}
    </div>
@endsection

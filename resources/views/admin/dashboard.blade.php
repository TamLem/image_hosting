@extends('admin.layout', ['title' => 'Admin Dashboard'])

@section('content')
    <h1>Dashboard</h1>

    <div class="grid">
        <div class="panel">
            <div class="muted">Assets</div>
            <h2>{{ $totalAssets }}</h2>
        </div>
        <div class="panel">
            <div class="muted">Variants</div>
            <h2>{{ $enabledVariantCount }} / {{ $variantCount }} enabled</h2>
        </div>
        @foreach ($statusCounts as $status => $count)
            <div class="panel">
                <div class="muted">{{ ucfirst($status) }}</div>
                <h2>{{ $count }}</h2>
            </div>
        @endforeach
    </div>

    <div class="panel">
        <div class="actions" style="justify-content: space-between;">
            <h2>Recent assets</h2>
            <a class="button" href="{{ route('admin.uploads.create') }}">Upload asset</a>
        </div>

        @include('admin.assets._table', ['assets' => $recentAssets])
    </div>
@endsection

@extends('admin.layout', ['title' => 'Assets'])

@section('content')
    <div class="actions" style="justify-content: space-between;">
        <h1>Assets</h1>
        <a class="button" href="{{ route('admin.uploads.create') }}">Upload asset</a>
    </div>

    <div class="panel">
        <form method="get" action="{{ route('admin.assets.index') }}" class="grid">
            <input type="hidden" name="view" value="{{ $viewMode }}">
            <div class="field">
                <label for="owner_user_id">Owner user ID</label>
                <input id="owner_user_id" name="owner_user_id" value="{{ $filters['owner_user_id'] ?? '' }}">
            </div>
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->value }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field" style="align-self: end;">
                <button type="submit">Filter</button>
                <a class="button secondary" href="{{ route('admin.assets.index') }}">Reset</a>
            </div>
        </form>
    </div>

    <div class="view-tabs">
        <a class="{{ $viewMode === 'table' ? 'active' : '' }}" href="{{ route('admin.assets.index', [...$filters, 'view' => 'table']) }}">Table</a>
        <a class="{{ $viewMode === 'gallery' ? 'active' : '' }}" href="{{ route('admin.assets.index', [...$filters, 'view' => 'gallery']) }}">Gallery</a>
    </div>

    @if ($viewMode === 'gallery')
        @include('admin.assets._gallery', ['assets' => $assets])
    @else
        @include('admin.assets._table', ['assets' => $assets])
    @endif

    <div class="pagination">
        {{ $assets->links() }}
    </div>
@endsection

@extends('admin.layout', ['title' => 'Create API Client'])

@section('content')
    <div class="actions" style="justify-content: space-between;">
        <h1>Create API client</h1>
        <a class="button secondary" href="{{ route('admin.api-clients.index') }}">Back to API clients</a>
    </div>

    <div class="panel">
        <form method="post" action="{{ route('admin.api-clients.store') }}">
            @csrf
            <div class="field">
                <label for="name">Name</label>
                <input id="name" name="name" value="{{ old('name') }}" required autofocus>
            </div>
            <div class="field">
                <label for="client_id">Client ID</label>
                <input id="client_id" name="client_id" value="{{ old('client_id') }}" placeholder="consumer-production">
                <div class="muted">Optional. Use letters, numbers, dot, underscore, colon, or dash.</div>
            </div>
            <input type="hidden" name="enabled" value="0">
            <label class="checkbox">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', true))>
                Enabled
            </label>
            <div style="margin-top: 16px;">
                <button type="submit">Create client</button>
            </div>
        </form>
    </div>
@endsection

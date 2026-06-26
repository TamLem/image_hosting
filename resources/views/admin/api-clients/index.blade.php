@extends('admin.layout', ['title' => 'API Clients'])

@section('content')
    <div class="actions" style="justify-content: space-between;">
        <h1>API clients</h1>
        <a class="button" href="{{ route('admin.api-clients.create') }}">Create API client</a>
    </div>

    @if (session('api_client_secret'))
        <div class="panel">
            <h2>New secret</h2>
            <p class="muted">This secret is shown once. Store it in the consuming service configuration now.</p>
            <table>
                <tbody>
                <tr><th>Client ID</th><td class="mono">{{ session('api_client_id') }}</td></tr>
                <tr><th>Bearer token</th><td class="mono">{{ session('api_client_secret') }}</td></tr>
                </tbody>
            </table>
        </div>
    @endif

    <table>
        <thead>
        <tr>
            <th>Name</th>
            <th>Client ID</th>
            <th>Status</th>
            <th>Usage</th>
            <th>Created</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($clients as $client)
            <tr>
                <td>{{ $client->name }}</td>
                <td class="mono">{{ $client->client_id }}</td>
                <td><span class="badge">{{ $client->enabled ? 'enabled' : 'disabled' }}</span></td>
                <td>
                    {{ number_format($client->request_count) }} requests
                    <br><span class="muted">Last used: {{ $client->last_used_at?->format('Y-m-d H:i') ?? 'never' }}</span>
                </td>
                <td>{{ $client->created_at?->format('Y-m-d H:i') }}</td>
                <td>
                    <div class="actions">
                        <form method="post" action="{{ route('admin.api-clients.rotate', $client) }}" onsubmit="return confirm('Rotate this client secret? The old secret will stop working.');">
                            @csrf
                            @method('PATCH')
                            <button type="submit">Rotate</button>
                        </form>
                        @if ($client->enabled)
                            <form method="post" action="{{ route('admin.api-clients.disable', $client) }}">
                                @csrf
                                @method('PATCH')
                                <button class="secondary" type="submit">Disable</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('admin.api-clients.enable', $client) }}">
                                @csrf
                                @method('PATCH')
                                <button class="secondary" type="submit">Enable</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('admin.api-clients.destroy', $client) }}" onsubmit="return confirm('Revoke this API client?');">
                            @csrf
                            @method('DELETE')
                            <button class="danger" type="submit">Revoke</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="muted">No API clients found.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <div class="pagination">
        {{ $clients->links() }}
    </div>
@endsection

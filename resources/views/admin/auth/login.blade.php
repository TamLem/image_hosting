@extends('admin.layout', ['title' => 'Admin Login'])

@section('content')
    <div class="panel" style="max-width: 420px; margin: 60px auto;">
        <h1>Admin login</h1>
        <p class="muted">Use a provisioned database admin account.</p>

        <form method="post" action="{{ route('admin.login.store') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
            </div>
            <button type="submit">Login</button>
        </form>
    </div>
@endsection

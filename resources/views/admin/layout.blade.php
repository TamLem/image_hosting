<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Image Admin' }}</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        body { margin: 0; background: #f6f7f9; color: #17202a; }
        a { color: #155eef; text-decoration: none; }
        a:hover { text-decoration: underline; }
        header { background: #111827; color: white; padding: 14px 24px; display: flex; gap: 18px; align-items: center; }
        header a { color: white; }
        header nav { display: flex; gap: 14px; flex: 1; }
        header form { margin: 0; }
        main { max-width: 1180px; margin: 0 auto; padding: 24px; }
        h1 { margin-top: 0; }
        table { width: 100%; border-collapse: collapse; background: white; border: 1px solid #dde1e6; }
        th, td { padding: 10px 12px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 13px; text-transform: uppercase; letter-spacing: .03em; }
        input, select, button { font: inherit; }
        input, select { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: white; }
        button, .button { display: inline-block; border: 0; border-radius: 6px; padding: 8px 12px; background: #155eef; color: white; cursor: pointer; text-decoration: none; }
        button.secondary, .button.secondary { background: #475569; }
        button.danger { background: #b42318; }
        .panel { background: white; border: 1px solid #dde1e6; border-radius: 10px; padding: 18px; margin-bottom: 18px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-weight: 650; margin-bottom: 6px; }
        .checkbox { display: flex; align-items: center; gap: 8px; }
        .checkbox input { width: auto; }
        .flash { padding: 10px 12px; border-radius: 8px; background: #ecfdf3; color: #027a48; margin-bottom: 18px; }
        .errors { padding: 10px 12px; border-radius: 8px; background: #fef3f2; color: #b42318; margin-bottom: 18px; }
        .muted { color: #64748b; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 13px; word-break: break-all; }
        .actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .badge { display: inline-block; border-radius: 999px; padding: 2px 8px; background: #e2e8f0; font-size: 12px; }
        .pagination { margin-top: 16px; }
        .view-tabs { display: flex; gap: 8px; margin-bottom: 18px; }
        .view-tabs a { padding: 6px 10px; border-radius: 999px; background: #e2e8f0; color: #17202a; }
        .view-tabs a.active { background: #155eef; color: white; }
        .gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 14px; }
        .gallery-card { display: block; background: white; border: 1px solid #dde1e6; border-radius: 10px; overflow: hidden; color: inherit; }
        .gallery-card:hover { text-decoration: none; border-color: #155eef; }
        .gallery-thumb { aspect-ratio: 1 / 1; display: flex; align-items: center; justify-content: center; background: #e5e7eb; }
        .gallery-thumb img { max-width: 100%; max-height: 100%; object-fit: contain; display: block; }
        .gallery-meta { padding: 10px; display: grid; gap: 6px; }
        summary { cursor: pointer; font-weight: 650; }
        pre { white-space: pre-wrap; background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; }
    </style>
</head>
<body>
@auth
@if (auth()->user()?->is_admin)
    <header>
        <strong>Image Admin</strong>
        <nav>
            <a href="{{ route('admin.dashboard') }}">Dashboard</a>
            <a href="{{ route('admin.assets.index') }}">Assets</a>
            <a href="{{ route('admin.uploads.create') }}">Upload</a>
            <a href="{{ route('admin.variants.index') }}">Variants</a>
            <a href="{{ route('admin.api-clients.index') }}">API clients</a>
            <a href="{{ route('health.ready') }}">Readiness</a>
        </nav>
        <form method="post" action="{{ route('admin.logout') }}">
            @csrf
            <button class="secondary" type="submit">Logout</button>
        </form>
    </header>
@endif
@endauth

<main>
    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="errors">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>
</body>
</html>

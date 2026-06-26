@extends('admin.layout', ['title' => 'Upload Asset'])

@section('content')
    <h1>Upload asset</h1>

    <div class="panel">
        <form method="post" action="{{ route('admin.uploads.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="owner_user_id">Owner user ID</label>
                <input id="owner_user_id" name="owner_user_id" value="{{ old('owner_user_id') }}" required>
            </div>
            <div class="field">
                <label for="image">Image</label>
                <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
                <p class="muted">Maximum upload: {{ number_format((int) $maximumUploadKib) }} KiB. Supported: JPEG, PNG, WebP.</p>
            </div>
            <button type="submit">Upload and process</button>
        </form>
    </div>
@endsection

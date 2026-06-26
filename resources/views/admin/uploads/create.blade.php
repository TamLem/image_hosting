@extends('admin.layout', ['title' => 'Upload Asset'])

@section('content')
    <h1>Upload asset</h1>

    <div class="panel">
        <form id="direct-upload-form" method="post" action="{{ route('admin.uploads.store') }}">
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
            <button id="upload-button" type="submit">Upload and process</button>
            <p id="upload-status" class="muted" aria-live="polite"></p>
        </form>
    </div>

    <script>
        document.getElementById('direct-upload-form').addEventListener('submit', async (event) => {
            event.preventDefault();

            const form = event.currentTarget;
            const button = document.getElementById('upload-button');
            const status = document.getElementById('upload-status');
            const ownerUserId = document.getElementById('owner_user_id').value;
            const file = document.getElementById('image').files[0];
            const maximumBytes = {{ (int) $maximumUploadKib * 1024 }};

            if (!file) {
                status.textContent = 'Choose an image first.';
                return;
            }

            if (file.size > maximumBytes) {
                status.textContent = `Selected file is too large. Maximum is {{ number_format((int) $maximumUploadKib) }} KiB.`;
                return;
            }

            button.disabled = true;
            status.textContent = 'Creating upload intent...';

            try {
                const intentResponse = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        owner_user_id: ownerUserId,
                        declared_filename: file.name,
                        declared_media_type: file.type,
                        declared_bytes: file.size,
                    }),
                });

                const intent = await intentResponse.json();

                if (!intentResponse.ok) {
                    throw new Error(intent.message || 'Upload intent could not be created.');
                }

                status.textContent = 'Uploading image bytes...';

                const uploadResponse = await fetch(intent.uploadUrl, {
                    method: 'PUT',
                    headers: {
                        'Authorization': `Bearer ${intent.uploadToken}`,
                        'Content-Type': file.type,
                    },
                    body: file,
                });

                if (!uploadResponse.ok) {
                    let detail = 'Upload failed.';

                    try {
                        const error = await uploadResponse.json();
                        detail = error.message || detail;
                    } catch (error) {
                        detail = await uploadResponse.text() || detail;
                    }

                    throw new Error(detail);
                }

                status.textContent = 'Upload processed. Opening asset...';
                window.location.assign(intent.showUrl);
            } catch (error) {
                status.textContent = error.message || 'Upload failed.';
                button.disabled = false;
            }
        });
    </script>
@endsection

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Services\Media\UploadAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ApiClientController extends Controller
{
    public function __construct(private readonly UploadAuthorization $authorization) {}

    public function index(): View
    {
        return view('admin.api-clients.index', [
            'clients' => ApiClient::query()
                ->latest()
                ->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.api-clients.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'client_id' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[A-Za-z0-9._:-]+$/',
                Rule::unique(ApiClient::class, 'client_id'),
            ],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $secret = $this->authorization->generateToken();
        $clientId = $validated['client_id']
            ?? Str::slug($validated['name']).'-'.Str::lower(Str::random(8));

        ApiClient::query()->create([
            'name' => $validated['name'],
            'client_id' => $clientId,
            'secret_hash' => $this->authorization->hashToken($secret),
            'enabled' => (bool) ($validated['enabled'] ?? true),
        ]);

        return redirect()
            ->route('admin.api-clients.index')
            ->with('status', 'API client created. Copy the secret now; it will not be shown again.')
            ->with('api_client_secret', $secret)
            ->with('api_client_id', $clientId);
    }

    public function rotate(ApiClient $apiClient): RedirectResponse
    {
        $secret = $this->authorization->generateToken();

        $apiClient->forceFill([
            'secret_hash' => $this->authorization->hashToken($secret),
        ])->save();

        return redirect()
            ->route('admin.api-clients.index')
            ->with('status', 'API client secret rotated. Copy the new secret now; it will not be shown again.')
            ->with('api_client_secret', $secret)
            ->with('api_client_id', $apiClient->client_id);
    }

    public function enable(ApiClient $apiClient): RedirectResponse
    {
        $apiClient->forceFill(['enabled' => true])->save();

        return redirect()
            ->route('admin.api-clients.index')
            ->with('status', 'API client enabled.');
    }

    public function disable(ApiClient $apiClient): RedirectResponse
    {
        $apiClient->forceFill(['enabled' => false])->save();

        return redirect()
            ->route('admin.api-clients.index')
            ->with('status', 'API client disabled.');
    }

    public function destroy(ApiClient $apiClient): RedirectResponse
    {
        $apiClient->forceFill(['enabled' => false])->save();

        return redirect()
            ->route('admin.api-clients.index')
            ->with('status', 'API client revoked.');
    }
}

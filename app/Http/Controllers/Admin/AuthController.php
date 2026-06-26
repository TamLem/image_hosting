<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (session()->get('image_admin_authenticated') === true) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $configuredUsername = (string) config('image_service.admin.username', 'admin');
        $configuredPassword = config('image_service.admin.password');

        $valid = is_string($configuredPassword)
            && $configuredPassword !== ''
            && hash_equals($configuredUsername, $validated['username'])
            && hash_equals($configuredPassword, $validated['password']);

        if (! $valid) {
            return back()
                ->withErrors(['username' => 'Invalid admin credentials.'])
                ->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('image_admin_authenticated', true);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget('image_admin_authenticated');
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}

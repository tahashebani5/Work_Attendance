<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        return Auth::user()?->canUseAdminPanel() ? redirect()->route('admin.dashboard') : view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Admins, and employees who manage a department (they only see their own teams).
        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => __('Wrong email or password.')])->onlyInput('email');
        }

        if (! Auth::user()->canUseAdminPanel()) {
            Auth::logout();

            return back()->withErrors(['email' => __('Wrong email or password.')])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    /** Switch the admin panel language (English / Arabic). */
    public function language(Request $request, string $lang): RedirectResponse
    {
        $request->session()->put('lang', $lang);

        return back();
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}

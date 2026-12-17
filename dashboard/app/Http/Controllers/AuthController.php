<?php

namespace App\Http\Controllers;

use App\Services\ApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        return $request->session()->has('api_token') ? redirect()->route('dashboard') : view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'البريد الإلكتروني', 'password' => 'كلمة المرور']);

        try {
            $result = $this->api->login($data['email'], $data['password'], $request->boolean('remember'));
        } catch (ApiException $e) {
            if ($e->status === 0) {
                throw $e;
            }

            return back()->withErrors(['email' => $e->errors['email'][0] ?? $e->getMessage()])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put([
            'api_token' => $result['token'],
            'api_user' => $result['user'],
            'api_expires_at' => $result['expires_at'] ?? null,
        ]);

        return redirect()->intended(route('dashboard'))->with('status', 'أهلًا '.$result['user']['name']);
    }

    public function logout(Request $request): RedirectResponse
    {
        try {
            $this->api->post('auth/logout');
        } catch (ApiException) {
            // Already signed out on the server: nothing to do.
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'تم تسجيل الخروج.');
    }

    public function editPassword(): View
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->api->put('auth/password', $request->only('current_password', 'password', 'password_confirmation'));

        return $this->done('تم تغيير كلمة المرور. تم تسجيل الخروج من الجلسات الأخرى.');
    }
}

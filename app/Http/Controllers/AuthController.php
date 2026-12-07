<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use App\Models\User;

class AuthController extends Controller
{
    private const ATTEMPTS_PER_LOGIN = 5;

    private const ATTEMPTS_PER_IP = 50;

    private const LOGIN_DECAY_SECONDS = 60;
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        if (! $request->filled('login') && $request->filled('email')) {
            $request->merge(['login' => $request->input('email')]);
        }

        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');
        $login = trim($credentials['login']);
        $ipKey = 'crm-login-ip:'.hash('sha256', (string) $request->ip());
        $loginKey = 'crm-login-account:'.hash('sha256', Str::lower($login).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($loginKey, self::ATTEMPTS_PER_LOGIN)
            || RateLimiter::tooManyAttempts($ipKey, self::ATTEMPTS_PER_IP)) {
            return back()->withErrors(['login' => 'Too many sign-in attempts. Try again shortly.'])->onlyInput('login');
        }

        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::query()
            ->where($field, $login)
            ->where('is_active', true)
            ->first();

        if ($user && Hash::check($credentials['password'], $user->password)) {
            RateLimiter::clear($loginKey);
            Auth::login($user, $remember);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($loginKey, self::LOGIN_DECAY_SECONDS);
        RateLimiter::hit($ipKey, self::LOGIN_DECAY_SECONDS);

        return back()
            ->withErrors(['login' => 'The supplied credentials could not be verified.'])
            ->onlyInput('login');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

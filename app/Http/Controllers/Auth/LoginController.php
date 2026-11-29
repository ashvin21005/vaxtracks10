<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required'],
        ]);

        $throttleKey = Str::transliterate(Str::lower(trim($credentials['login']))).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            event(new Lockout($request));

            return back()->withErrors([
                'login' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ])->onlyInput('login');
        }

        $user = $this->findUserForLogin($credentials['login']);

        if ($user && $user->isActive() && Auth::attempt([
            'email' => $user->email,
            'password' => $credentials['password'],
            'account_status' => 'ACTIVE',
        ], $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return redirect()->route($user->must_change_password ? 'password.change' : 'dashboard');
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        return back()->withErrors([
            'login' => 'The provided credentials do not match our records.',
        ])->onlyInput('login');
    }

    /**
     * Resolve the account by email or username; fall back to the display name only when exactly
     * one account has it, so an ambiguous name can never sign in to the wrong account.
     */
    private function findUserForLogin(string $login): ?User
    {
        $matches = User::query()
            ->where('email', $login)
            ->orWhere('username', $login)
            ->limit(2)
            ->get();

        if ($matches->isEmpty()) {
            $matches = User::query()->where('name', $login)->limit(2)->get();
        }

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

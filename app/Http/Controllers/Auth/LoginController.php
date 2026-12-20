<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'login' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);
        $identifier = trim((string) ($validated['login'] ?? $validated['email'] ?? ''));
        $errorField = $request->filled('login') ? 'login' : 'email';
        if ($identifier === '') {
            return back()->withErrors([$errorField => 'Masukkan username atau email.']);
        }

        $throttleKey = Str::transliterate(Str::lower($identifier).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttleKey) / 60));

            return back()->withErrors([$errorField => 'Terlalu banyak percobaan login. Akun terkunci sementara selama '.$minutes.' menit. Coba lagi nanti.'])
                ->onlyInput($errorField);
        }

        $normalizedIdentifier = mb_strtolower($identifier);
        $user = User::query()
            ->where('username', $normalizedIdentifier)
            ->orWhereRaw('LOWER(email) = ?', [$normalizedIdentifier])
            ->first();

        $mayAuthenticate = $user
            && Hash::check($validated['password'], $user->password)
            && ($user->is_active || $user->must_change_password);

        if (! $mayAuthenticate) {
            RateLimiter::hit($throttleKey, 900);
            app(AuditLogger::class)->log(null, 'auth.login', 'failure');

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttleKey) / 60));

                return back()->withErrors([$errorField => 'Terlalu banyak percobaan login gagal (5 kali). Akun terkunci sementara selama '.$minutes.' menit. Coba lagi nanti.'])
                    ->onlyInput($errorField);
            }

            return back()->withErrors([$errorField => 'Username/email atau password tidak dapat digunakan.'])
                ->onlyInput($errorField);
        }

        RateLimiter::clear($throttleKey);
        $previousUser = $request->user();
        $switchedAccount = $previousUser !== null && $previousUser->id !== $user->id;
        if ($previousUser !== null) {
            if ($switchedAccount) {
                app(AuditLogger::class)->log($previousUser, 'auth.logout', 'success', 'user', $previousUser->id);
            }
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        app(AuditLogger::class)->log($user, 'auth.login', 'success', 'user', $user->id);

        if ($user->must_change_password) {
            return redirect()->route('password.first-login');
        }

        return $switchedAccount
            ? redirect('/dashboard')
            : redirect()->intended('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        app(AuditLogger::class)->log($request->user(), 'auth.logout', 'success', 'user', $request->user()->id);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}

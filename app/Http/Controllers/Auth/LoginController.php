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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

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

        $normalizedIdentifier = mb_strtolower($identifier);
        $user = User::query()
            ->where('username', $normalizedIdentifier)
            ->orWhereRaw('LOWER(email) = ?', [$normalizedIdentifier])
            ->first();

        $throttleKeys = [Str::transliterate($normalizedIdentifier.'|'.$request->ip())];
        if ($user !== null) {
            $throttleKeys[] = 'user-login:'.$user->id;
        }

        if (collect($throttleKeys)->contains(fn (string $key): bool => RateLimiter::tooManyAttempts($key, 5))) {
            $seconds = max(array_map(fn (string $key): int => RateLimiter::availableIn($key), $throttleKeys));
            $minutes = max(1, (int) ceil($seconds / 60));

            return back()->withErrors([$errorField => 'Terlalu banyak percobaan login. Akun terkunci sementara selama '.$minutes.' menit. Coba lagi nanti.'])
                ->onlyInput($errorField);
        }

        $passwordMatches = $user
            ? Hash::check($validated['password'], $user->password)
            : Hash::check($validated['password'], '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

        $mayAuthenticate = $user
            && $passwordMatches
            && ($user->is_active || $user->must_change_password);

        if (! $mayAuthenticate) {
            foreach ($throttleKeys as $key) {
                RateLimiter::hit($key, 900);
            }
            app(AuditLogger::class)->log(null, 'auth.login', 'failure');

            if (collect($throttleKeys)->contains(fn (string $key): bool => RateLimiter::tooManyAttempts($key, 5))) {
                $seconds = max(array_map(fn (string $key): int => RateLimiter::availableIn($key), $throttleKeys));
                $minutes = max(1, (int) ceil($seconds / 60));

                return back()->withErrors([$errorField => 'Terlalu banyak percobaan login gagal (5 kali). Akun terkunci sementara selama '.$minutes.' menit. Coba lagi nanti.'])
                    ->onlyInput($errorField);
            }

            return back()->withErrors([$errorField => 'Username/email atau password tidak dapat digunakan.'])
                ->onlyInput($errorField);
        }

        foreach ($throttleKeys as $key) {
            RateLimiter::clear($key);
        }
        $previousUser = $request->user();
        $switchedAccount = $previousUser !== null && $previousUser->id !== $user->id;
        if ($previousUser !== null) {
            if ($previousUser->active_session_id !== null && $previousUser->active_session_id === $request->session()->get('sitera_session_id')) {
                $previousUser->revokeSessions()->save();
            }
            $previousUser->purgeStoredSessions();
            if ($switchedAccount) {
                app(AuditLogger::class)->log($previousUser, 'auth.logout', 'success', 'user', $previousUser->id);
            }
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $user->purgeStoredSessions();
        $user->forceFill(['remember_token' => null])->save();
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $sessionToken = Str::random(40);
        $request->session()->put('sitera_session_id', $sessionToken);
        $user->forceFill(['active_session_id' => $sessionToken])->save();
        app(AuditLogger::class)->log($user, 'auth.login', 'success', 'user', $user->id);

        if ($user->must_change_password) {
            return redirect()->route('password.first-login');
        }

        if ($switchedAccount) {
            $request->session()->forget('url.intended');

            return redirect('/dashboard');
        }

        return redirect($this->resolveSafeIntendedUrl($request, $user));
    }

    private function resolveSafeIntendedUrl(Request $request, User $user): string
    {
        $intended = $request->session()->pull('url.intended');
        if (! is_string($intended) || trim($intended) === '') {
            return '/dashboard';
        }

        $parts = parse_url($intended);
        if ($parts === false) {
            return '/dashboard';
        }

        if (isset($parts['host']) && strcasecmp($parts['host'], $request->getHost()) !== 0) {
            return '/dashboard';
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');
        if (in_array($path, ['/', '/login', '/logout', '/forgot-password', '/notifikasi/poll', '/password/first-login'], true)) {
            return '/dashboard';
        }

        try {
            $matchedRoute = Route::getRoutes()->match(Request::create($intended, 'GET'));
        } catch (Throwable) {
            return '/dashboard';
        }

        $userRole = $user->role?->code;
        foreach ($matchedRoute->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'role:')) {
                continue;
            }

            $allowedRoles = array_map('trim', explode(',', substr($middleware, 5)));
            if (! in_array($userRole, $allowedRoles, true)) {
                return '/dashboard';
            }
        }

        return $intended;
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        app(AuditLogger::class)->log($user, 'auth.logout', 'success', 'user', $user->id);
        if ($user->active_session_id !== null && $user->active_session_id === $request->session()->get('sitera_session_id')) {
            $user->revokeSessions()->save();
        }
        $user->purgeStoredSessions();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}

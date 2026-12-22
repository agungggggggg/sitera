<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($user->active_session_id !== null && $user->active_session_id !== $request->session()->get('sitera_session_id')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Sesi Anda telah berakhir karena akun ini masuk di perangkat atau browser lain.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'session_replaced' => true,
                    'redirect_url' => route('login', ['reason' => 'session_replaced']),
                ], 401);
            }

            return redirect()->route('login')->withErrors(['login' => $message]);
        }

        if ($user->must_change_password) {
            if ($request->routeIs('password.first-login', 'password.first-login.update', 'logout')) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Anda harus mengganti password sebelum melanjutkan.',
                    'redirect_url' => route('password.first-login'),
                ], 401);
            }

            return redirect()->route('password.first-login');
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Akun ini sedang dinonaktifkan. Hubungi Super Admin.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'redirect_url' => route('login'),
                ], 401);
            }

            return redirect()->route('login')->withErrors(['login' => $message]);
        }

        return $next($request);
    }
}

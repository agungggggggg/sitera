<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FirstPasswordChangeController extends Controller
{
    public function edit(Request $request): View
    {
        abort_unless($request->user()->must_change_password, 404);

        return view('auth.first-password-change', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 404);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s().]+$/'],
            'email_confirmation' => ['nullable', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:10', 'confirmed', 'max:255'],
        ]);

        if ($request->filled('email_confirmation')
            && mb_strtolower(trim((string) $validated['email_confirmation'])) !== mb_strtolower((string) $user->email)) {
            throw ValidationException::withMessages([
                'email_confirmation' => 'Email yang diketik ulang tidak cocok dengan email akun ini.',
            ]);
        }

        $normalizedPassword = mb_strtolower(trim($validated['password']));
        $emailLocal = $user->email && str_contains((string) $user->email, '@')
            ? mb_strtolower(trim(explode('@', (string) $user->email, 2)[0]))
            : null;
        $forbiddenValues = array_unique(array_filter([
            $user->username ? mb_strtolower(trim((string) $user->username)) : null,
            $user->email ? mb_strtolower(trim((string) $user->email)) : null,
            $emailLocal,
            $user->kabupaten ? mb_strtolower(trim((string) $user->kabupaten)) : null,
        ]));
        foreach ($forbiddenValues as $forbidden) {
            if ($normalizedPassword === $forbidden || (mb_strlen($forbidden) >= 3 && str_contains($normalizedPassword, $forbidden))) {
                throw ValidationException::withMessages([
                    'password' => 'Password baru tidak boleh sama dengan atau mengandung username, email, atau nama kabupaten.',
                ]);
            }
        }

        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Password baru harus berbeda dari password awal.']);
        }

        DB::transaction(function () use ($user, $validated): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($lockedUser->must_change_password, 404);
            if (Hash::check($validated['password'], $lockedUser->password)) {
                throw ValidationException::withMessages(['password' => 'Password baru harus berbeda dari password awal.']);
            }
            $identityChanged = $lockedUser->name !== $validated['name']
                || ($lockedUser->contact ?? null) !== ($validated['contact'] ?? null);

            $lockedUser->forceFill([
                'name' => $validated['name'],
                'contact' => $validated['contact'] ?? null,
                'password' => Hash::make($validated['password']),
                'must_change_password' => false,
                'is_active' => true,
                'pic_verified_at' => $identityChanged ? null : $lockedUser->pic_verified_at,
                'pic_verified_by' => $identityChanged ? null : $lockedUser->pic_verified_by,
            ])->revokeSessions()->save();
        });

        $user->purgeStoredSessions();
        app(AuditLogger::class)->log($user, 'user.password_reset', 'success', 'user', $user->id);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Akun berhasil diverifikasi dan diaktifkan. Silakan masuk menggunakan email dan password baru Anda.');
    }
}

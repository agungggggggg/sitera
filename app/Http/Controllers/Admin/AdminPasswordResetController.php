<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class AdminPasswordResetController extends Controller
{
    public function forgot(): View
    {
        return view('auth.forgot-password');
    }

    public function reset(User $user): RedirectResponse
    {
        if ($user->is(request()->user())) {
            throw ValidationException::withMessages(['user' => 'Akun Super Admin yang sedang digunakan tidak dapat direset dari menu ini.']);
        }

        if (! $user->is_active && ! $user->must_change_password) {
            throw ValidationException::withMessages(['user' => 'Aktifkan akun terlebih dahulu sebelum mereset password.']);
        }

        $defaultPassword = config('sitera.default_password');

        if (! is_string($defaultPassword) || $defaultPassword === '') {
            throw new RuntimeException('SITERA_DEFAULT_PASSWORD belum dikonfigurasi.');
        }

        $user->forceFill([
            'password' => Hash::make($defaultPassword),
            'is_active' => false,
            'must_change_password' => true,
            'active_session_id' => null,
            'remember_token' => null,
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        app(AuditLogger::class)->log(request()->user(), 'user.password_reset', 'success', 'user', $user->id);

        return redirect('/admin-only?view=accounts')->with('status', 'Password awal akun diperbarui. Pengguna harus mengganti password saat login berikutnya. Nilai password tidak ditampilkan.');
    }
}

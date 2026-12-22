<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\RegionCatalog;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    /**
     * Placeholder identity used until the account owner completes first-login activation.
     */
    private const PENDING_NAME = 'Pengguna Baru';

    public function verifyPic(Request $request, User $user): RedirectResponse
    {
        abort_unless(
            $user->role?->code === 'pelapor_daerah'
            && (filled($user->contact) || ! $user->must_change_password),
            404
        );

        $alreadyVerified = DB::transaction(function () use ($request, $user): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->pic_verified_at) {
                return true;
            }

            $locked->forceFill([
                'pic_verified_at' => now(),
                'pic_verified_by' => $request->user()->id,
            ])->save();

            return false;
        });

        if ($alreadyVerified) {
            return redirect('/admin-only?view=accounts')->with('status', 'PIC akun tersebut sudah diverifikasi.');
        }

        $user->refresh();
        app(AuditLogger::class)->log($request->user(), 'user.pic_verified', 'success', 'user', $user->id);

        $accountLabel = $user->username ?: $user->email;
        $picName = filled($user->name) && trim((string) $user->name) !== self::PENDING_NAME
            ? trim((string) $user->name)
            : null;
        $statusMessage = $picName !== null
            ? 'PIC '.$picName.' (akun '.$accountLabel.') berhasil diverifikasi. Status aktivasi password tidak berubah.'
            : 'PIC akun '.$accountLabel.' berhasil diverifikasi. Status aktivasi password tidak berubah.';

        return redirect('/admin-only?view=accounts')->with('status', $statusMessage);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Akun Super Admin yang sedang digunakan tidak dapat dihapus.']);
        }

        $displayLabel = $user->username ?: $user->email;

        DB::transaction(function () use ($user): void {
            $this->releaseTrashedIdentity($user);
            $user->delete();
        });

        app(AuditLogger::class)->log($request->user(), 'user.deleted', 'success', 'user', $user->id);

        return redirect('/admin-only?view=accounts')->with('status', 'Akun '.$displayLabel.' dihapus dari daftar aktif. Riwayat laporan tetap dipertahankan.');
    }

    public function setActive(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Akun Super Admin yang sedang digunakan tidak dapat dinonaktifkan.']);
        }
        if ($user->must_change_password && $validated['is_active']) {
            throw ValidationException::withMessages(['user' => 'Pengguna harus menyelesaikan penggantian password pertama sebelum akun diaktifkan.']);
        }

        $user->forceFill(['is_active' => $validated['is_active']]);
        if (! $validated['is_active']) {
            $user->revokeSessions();
        }
        $user->save();

        if (! $validated['is_active']) {
            $user->purgeStoredSessions();
        }

        app(AuditLogger::class)->log($request->user(), 'user.status_changed', 'success', 'user', $user->id, ['is_active' => (bool) $user->is_active]);

        return redirect('/admin-only?view=accounts')->with('status', $validated['is_active'] ? 'Akun berhasil diaktifkan.' : 'Akun berhasil dinonaktifkan.');
    }

    public function store(Request $request, RegionCatalog $regions): RedirectResponse
    {
        abort_unless(is_string(config('sitera.default_password')) && config('sitera.default_password') !== '', 503, 'Password default belum dikonfigurasi.');

        [$province, $regency] = $regions->normalizePair($request->input('provinsi'), $request->input('kabupaten'));
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email', ''))),
            'provinsi' => $province !== '' ? $province : null,
            'kabupaten' => $regency !== '' ? $regency : null,
        ]);

        $regencies = array_column($regions->regenciesFor($province), 'value');
        $validated = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])->exists()) {
                        $fail(__('validation.unique', ['attribute' => $attribute]));
                    }
                },
            ],
            'role' => ['required', Rule::in(['pelapor_daerah', 'verifikator_pusat', 'pimpinan_kementan'])],
            'provinsi' => ['nullable', 'required_if:role,pelapor_daerah', 'string', Rule::in($regions->provinceNames())],
            'kabupaten' => ['nullable', 'required_if:role,pelapor_daerah', 'string', Rule::in($regencies)],
        ]);

        $roleNames = [
            'pelapor_daerah' => 'Pelapor Daerah',
            'verifikator_pusat' => 'Verifikator Pusat',
            'pimpinan_kementan' => 'Pimpinan Kementan',
        ];
        $role = Role::firstOrCreate(['code' => $validated['role']], ['name' => $roleNames[$validated['role']]]);

        $createdUser = DB::transaction(function () use ($validated, $role): User {
            if ($validated['role'] === 'pelapor_daerah') {
                Role::query()->lockForUpdate()->findOrFail($role->id);

                $regionTaken = User::query()
                    ->where('role_id', $role->id)
                    ->whereRaw('LOWER(provinsi) = ?', [mb_strtolower($validated['provinsi'])])
                    ->whereRaw('LOWER(kabupaten) = ?', [mb_strtolower($validated['kabupaten'])])
                    ->exists();
                if ($regionTaken) {
                    throw ValidationException::withMessages(['kabupaten' => 'Wilayah ini sudah memiliki akun Pelapor.']);
                }
            }

            User::onlyTrashed()
                ->whereRaw('LOWER(email) = ?', [$validated['email']])
                ->get()
                ->each(fn (User $trashed): mixed => $this->releaseTrashedIdentity($trashed));

            return User::create([
                'username' => $this->deriveUniqueUsername($validated['email']),
                'name' => self::PENDING_NAME,
                'email' => $validated['email'],
                'contact' => null,
                'role_id' => $role->id,
                'provinsi' => $validated['provinsi'] ?? null,
                'kabupaten' => $validated['kabupaten'] ?? null,
                'password' => Hash::make(config('sitera.default_password')),
                'is_active' => false,
                'must_change_password' => true,
            ]);
        });

        app(AuditLogger::class)->log($request->user(), 'user.created', 'success', 'user', $createdUser->id);

        return redirect('/admin-only?view=accounts')->with('status', 'Akun '.$validated['email'].' dibuat. Status Menunggu aktivasi; pengguna melengkapi nama PIC dan membuat password baru saat login pertama.');
    }

    private function deriveUniqueUsername(string $email): string
    {
        $base = Str::lower(Str::before($email, '@'));
        $base = $base !== '' ? mb_substr($base, 0, 240, 'UTF-8') : 'user';
        $candidate = $base;
        $counter = 2;

        while (User::withTrashed()->whereRaw('LOWER(username) = ?', [mb_strtolower($candidate)])->exists()) {
            $suffix = '-'.$counter;
            $candidate = mb_substr($base, 0, 255 - mb_strlen($suffix), 'UTF-8').$suffix;
            $counter++;
        }

        return $candidate;
    }

    /**
     * Free unique email and username columns on a soft-deleted account so the address can be re-issued.
     */
    private function releaseTrashedIdentity(User $user): void
    {
        $suffix = '.deleted.'.$user->id.'.'.now()->timestamp;
        $maxPrefixLength = max(1, 255 - mb_strlen($suffix));
        $ownTombstone = '/\.deleted\.'.$user->id.'\.\d+$/';
        $alreadyReleased = fn (?string $value): bool => $user->trashed() && $value !== null && preg_match($ownTombstone, $value) === 1;

        $user->forceFill(['is_active' => false])->revokeSessions();
        $updates = [];

        if ($user->email !== null && ! $alreadyReleased($user->email)) {
            $updates['email'] = mb_substr($user->email, 0, $maxPrefixLength, 'UTF-8').$suffix;
        }

        if ($user->username !== null && ! $alreadyReleased($user->username)) {
            $updates['username'] = mb_substr($user->username, 0, $maxPrefixLength, 'UTF-8').$suffix;
        }

        $user->forceFill($updates)->save();
        $user->purgeStoredSessions();
    }
}

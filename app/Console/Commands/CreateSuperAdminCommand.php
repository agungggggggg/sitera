<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'sitera:create-admin
        {--email= : Email akun Super Admin}
        {--username= : Username login (opsional, default dari bagian sebelum @ email)}
        {--name= : Nama lengkap Super Admin}
        {--password= : Password minimal 10 karakter (ditanyakan secara rahasia jika kosong)}';

    protected $description = 'Membuat akun Super Admin awal SITERA secara aman.';

    public function handle(): int
    {
        $emailOption = $this->option('email');
        $emailInput = $emailOption !== null && trim((string) $emailOption) !== ''
            ? (string) $emailOption
            : (string) $this->ask('Email Super Admin');
        $email = mb_strtolower(trim($emailInput));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Alamat email tidak valid.');

            return self::FAILURE;
        }

        $nameOption = $this->option('name');
        $nameInput = $nameOption !== null && trim((string) $nameOption) !== ''
            ? (string) $nameOption
            : (string) $this->ask('Nama lengkap Super Admin', 'Super Admin SITERA');
        $name = trim($nameInput);

        if ($name === '') {
            $this->error('Nama lengkap Super Admin wajib diisi.');

            return self::FAILURE;
        }

        $defaultUsername = Str::lower(Str::before($email, '@'));
        $usernameOption = $this->option('username');
        if ($usernameOption !== null && trim((string) $usernameOption) !== '') {
            $usernameInput = (string) $usernameOption;
        } elseif ($emailOption === null || trim((string) $emailOption) === '') {
            $usernameInput = (string) $this->ask('Username login Super Admin', $defaultUsername);
        } else {
            $usernameInput = $defaultUsername;
        }
        $username = mb_strtolower(trim($usernameInput));

        if ($username === '') {
            $this->error('Username Super Admin wajib diisi.');

            return self::FAILURE;
        }

        $passwordOption = $this->option('password');
        if ($passwordOption !== null && (string) $passwordOption !== '') {
            $password = (string) $passwordOption;
        } else {
            $password = (string) $this->secret('Password (minimal 10 karakter)');
            $confirmation = (string) $this->secret('Konfirmasi password');

            if ($password !== $confirmation) {
                $this->error('Konfirmasi password tidak cocok.');

                return self::FAILURE;
            }
        }

        if (mb_strlen($password) < 10) {
            $this->error('Password harus memiliki minimal 10 karakter.');

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('Email tersebut sudah terdaftar pada akun aktif.');

            return self::FAILURE;
        }

        if (User::withTrashed()->where('username', $username)->exists()) {
            $this->error('Username tersebut sudah digunakan.');

            return self::FAILURE;
        }

        (new RoleSeeder)->run();
        $role = Role::query()->where('code', 'super_admin')->firstOrFail();

        $user = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => Hash::make($password),
            'role_id' => $role->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->info("Akun Super Admin berhasil dibuat: {$user->name} (username: {$user->username}, email: {$user->email}).");

        return self::SUCCESS;
    }
}

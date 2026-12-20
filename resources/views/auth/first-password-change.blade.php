<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#3d75aa">
    <title>Ubah Password — SITERA</title>
    <link rel="icon" type="image/webp" href="{{ asset('sitera/sitera-logo.webp') }}">
    <link rel="stylesheet" href="{{ asset('sitera/login/global.css') }}">
    <link rel="stylesheet" href="{{ asset('sitera/login/style.css') }}">
    <style>
        html, body { height: 100%; }
        body {
            position: relative;
            margin: 0;
            min-height: 100vh;
            min-height: 100svh;
            background: #2f4354;
            color: #0f172a;
            font-family: 'Inclusive Sans', 'DM Sans', Arial, Helvetica, sans-serif;
            overflow-x: hidden;
        }
        .auth-modal-backdrop-scene {
            position: fixed;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            pointer-events: none;
            filter: blur(6px);
            transform: scale(1.02);
        }
        .auth-modal-backdrop-scene .LOGI-nin { min-height: 100%; }
        .auth-modal-scrim {
            position: fixed;
            inset: 0;
            z-index: 1;
            background: rgba(15, 25, 38, 0.34);
            pointer-events: none;
        }
        .auth-modal-stage {
            position: relative;
            z-index: 2;
            min-height: 100vh;
            min-height: 100svh;
            display: grid;
            place-items: center;
            padding: 24px 16px;
        }
        .auth-modal-card {
            position: relative;
            width: min(100%, 440px);
            padding: 30px 32px 28px;
            border-radius: 16px;
            background: #ffffff;
            box-shadow: 0 24px 60px rgba(15, 35, 58, 0.28);
        }
        .auth-modal-exit-form {
            position: absolute;
            top: 16px;
            right: 16px;
            margin: 0;
        }
        .auth-modal-close {
            display: grid;
            place-items: center;
            width: 34px;
            height: 34px;
            padding: 0;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            background: #f8fafc;
            color: #475569;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
        }
        .auth-modal-close:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
            color: #0f172a;
            transform: translateY(-1px);
        }
        .auth-modal-close:focus-visible {
            outline: 2px solid #3d75aa;
            outline-offset: 2px;
        }
        .auth-modal-close svg {
            width: 16px;
            height: 16px;
            display: block;
        }
        .auth-modal-cancel-form {
            margin: 12px 0 0;
        }
        .auth-modal-cancel-link {
            display: block;
            width: 100%;
            padding: 6px 8px;
            border: 0;
            background: transparent;
            color: #475569;
            font-size: 12.5px;
            font-family: inherit;
            cursor: pointer;
            transition: color 0.15s ease;
        }
        .auth-modal-cancel-link:hover {
            color: #0f172a;
            text-decoration: underline;
        }
        .auth-modal-cancel-link:focus-visible {
            outline: 2px solid #3d75aa;
            outline-offset: 2px;
            border-radius: 4px;
        }
        .auth-modal-kicker {
            margin: 0 0 8px;
            color: #64748b;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .auth-modal-card h1 {
            margin: 0;
            color: #0f172a;
            font-size: 26px;
            line-height: 1.2;
            font-weight: 700;
            letter-spacing: -0.02em;
        }
        .auth-modal-intro {
            margin: 8px 0 20px;
            color: #475569;
            font-size: 12.5px;
            line-height: 1.5;
        }
        .auth-modal-errors {
            margin: 0 0 16px;
            padding: 10px 12px;
            border: 1px solid #f0cfca;
            border-radius: 8px;
            background: #fff7f6;
            color: #a1423c;
            font-size: 11.5px;
            line-height: 1.5;
        }
        .auth-modal-errors strong {
            display: block;
            margin-bottom: 3px;
        }
        .auth-modal-errors ul {
            margin: 0;
            padding-left: 16px;
        }
        .auth-field {
            margin-bottom: 14px;
        }
        .auth-field label {
            display: block;
            margin-bottom: 6px;
            color: #334155;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.35;
        }
        .auth-input-wrap {
            position: relative;
            display: flex;
            align-items: center;
            height: 44px;
            border: 1px solid #d5dbe2;
            border-radius: 6px;
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .auth-input-wrap:focus-within {
            border-color: #3d75aa;
            box-shadow: 0 0 0 3px rgba(61, 117, 170, 0.16);
        }
        .auth-input-wrap.invalid {
            border-color: #d98b84;
            background: #fffafa;
        }
        .auth-field-icon {
            display: grid;
            place-items: center;
            width: 38px;
            height: 100%;
            flex: none;
            color: #94a3b8;
            pointer-events: none;
        }
        .auth-field-icon svg {
            width: 17px;
            height: 17px;
            display: block;
        }
        .auth-input-wrap input {
            width: 100%;
            min-width: 0;
            height: 100%;
            padding: 0 12px 0 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: #0f172a;
            font-size: 13.5px;
            font-family: inherit;
        }
        .auth-input-wrap.has-toggle input {
            padding-right: 40px;
        }
        .auth-input-wrap input::placeholder {
            color: #94a3b8;
        }
        .auth-eye-toggle {
            position: absolute;
            right: 2px;
            top: 50%;
            transform: translateY(-50%);
            display: grid;
            place-items: center;
            width: 36px;
            height: 36px;
            padding: 0;
            border: 0;
            border-radius: 5px;
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            transition: color 0.15s ease;
        }
        .auth-eye-toggle:hover {
            color: #475569;
        }
        .auth-eye-toggle:focus-visible {
            outline: 2px solid #3d75aa;
            outline-offset: 1px;
        }
        .auth-eye-toggle svg {
            width: 18px;
            height: 18px;
            display: block;
        }
        .auth-eye-toggle .eye-off { display: none; }
        .auth-eye-toggle[aria-pressed="true"] .eye-on { display: none; }
        .auth-eye-toggle[aria-pressed="true"] .eye-off { display: block; }
        .auth-modal-submit {
            display: block;
            width: 100%;
            height: 46px;
            margin-top: 20px;
            padding: 0 16px;
            border: 0;
            border-radius: 6px;
            background: #3d75aa;
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(61, 117, 170, 0.25);
            transition: background 0.15s ease;
        }
        .auth-modal-submit:hover {
            background: #326392;
        }
        .auth-modal-submit:focus-visible {
            outline: 2px solid #3d75aa;
            outline-offset: 3px;
        }
        @media (max-width: 480px) {
            .auth-modal-stage { padding: 16px; }
            .auth-modal-card { padding: 24px 20px 22px; border-radius: 14px; }
            .auth-modal-card h1 { font-size: 24px; }
        }
    </style>
</head>
<body>
@include('auth.partials.login-backdrop')

<main class="auth-modal-stage">
    <section class="auth-modal-card" role="dialog" aria-modal="true" aria-labelledby="activation-title">
        <form class="auth-modal-exit-form" method="post" action="{{ route('logout') }}">
            @csrf
            <button class="auth-modal-close" type="submit" aria-label="Batalkan dan kembali ke login" title="Batalkan &amp; kembali ke login">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </form>
        <p class="auth-modal-kicker">PENGATURAN AKUN</p>
        <h1 id="activation-title">Ubah Password</h1>
        <p class="auth-modal-intro">Login pertama berhasil. Silakan ganti password bawaan agar akun dapat digunakan.</p>

        @if (isset($errors) && $errors->any())
            <div class="auth-modal-errors" role="alert">
                <strong>Aktivasi belum berhasil.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="post" action="{{ route('password.first-login.update') }}" autocomplete="on" novalidate>
            @csrf

            <div class="auth-field">
                <label for="name">PIC</label>
                <div class="auth-input-wrap{{ isset($errors) && $errors->has('name') ? ' invalid' : '' }}">
                    <span class="auth-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="7.5" r="4.5"/><path d="M4 21v-2a6.5 6.5 0 0 1 6.5-6.5h3A6.5 6.5 0 0 1 20 19v2H4z"/></svg>
                    </span>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="255" required autofocus autocomplete="name" placeholder="Masukkan Nama PIC">
                </div>
            </div>

            <div class="auth-field">
                <label for="contact">Nomor Kontak PIC</label>
                <div class="auth-input-wrap{{ isset($errors) && $errors->has('contact') ? ' invalid' : '' }}">
                    <span class="auth-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="7.5" r="4.5"/><path d="M4 21v-2a6.5 6.5 0 0 1 6.5-6.5h3A6.5 6.5 0 0 1 20 19v2H4z"/></svg>
                    </span>
                    <input id="contact" name="contact" type="tel" value="{{ old('contact', $user->contact) }}" maxlength="50" autocomplete="tel" placeholder="Nomor Kontak">
                </div>
            </div>

            <div class="auth-field">
                <label for="password">Password Baru</label>
                <div class="auth-input-wrap has-toggle{{ isset($errors) && $errors->has('password') ? ' invalid' : '' }}">
                    <span class="auth-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 10V7a4 4 0 0 1 8 0v3"/><rect x="5" y="10" width="14" height="11" rx="3" fill="currentColor" stroke="none"/><circle cx="12" cy="15.5" r="1.4" fill="#ffffff" stroke="none"/></svg>
                    </span>
                    <input id="password" name="password" type="password" minlength="10" required autocomplete="new-password" placeholder="Password baru">
                    <button class="auth-eye-toggle" id="toggle-password" type="button" aria-label="Tampilkan password baru" aria-controls="password" aria-pressed="false">
                        <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9.9 5.2A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.8 17.8 0 0 1-3.3 4.1M6.1 6.6A17.6 17.6 0 0 0 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4.4-.9"/><path d="M2 2l20 20"/></svg>
                    </button>
                </div>
            </div>

            <div class="auth-field">
                <label for="password_confirmation">Verifikasi Password</label>
                <div class="auth-input-wrap has-toggle{{ isset($errors) && $errors->has('password') ? ' invalid' : '' }}">
                    <span class="auth-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 10V7a4 4 0 0 1 8 0v3"/><rect x="5" y="10" width="14" height="11" rx="3" fill="currentColor" stroke="none"/><circle cx="12" cy="15.5" r="1.4" fill="#ffffff" stroke="none"/></svg>
                    </span>
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="10" required autocomplete="new-password" placeholder="Verifikasi password">
                    <button class="auth-eye-toggle" id="toggle-password-confirmation" type="button" aria-label="Tampilkan verifikasi password" aria-controls="password_confirmation" aria-pressed="false">
                        <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9.9 5.2A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.8 17.8 0 0 1-3.3 4.1M6.1 6.6A17.6 17.6 0 0 0 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4.4-.9"/><path d="M2 2l20 20"/></svg>
                    </button>
                </div>
            </div>

            <button class="auth-modal-submit" type="submit">Masuk</button>
        </form>

        <form class="auth-modal-cancel-form" method="post" action="{{ route('logout') }}">
            @csrf
            <button class="auth-modal-cancel-link" type="submit">Batalkan &amp; kembali ke login</button>
        </form>
    </section>
</main>

<script>
(() => {
    const wireToggle = (buttonId, inputId, showLabel, hideLabel) => {
        const toggle = document.getElementById(buttonId);
        const input = document.getElementById(inputId);
        if (!toggle || !input) return;
        toggle.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(show));
            toggle.setAttribute('aria-label', show ? hideLabel : showLabel);
        });
    };

    wireToggle('toggle-password', 'password', 'Tampilkan password baru', 'Sembunyikan password baru');
    wireToggle('toggle-password-confirmation', 'password_confirmation', 'Tampilkan verifikasi password', 'Sembunyikan verifikasi password');
})();
</script>
</body>
</html>

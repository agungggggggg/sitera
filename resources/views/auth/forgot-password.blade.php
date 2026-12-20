<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#3d75aa">
    <meta name="description" content="Panduan bantuan akses akun SITERA.">
    <title>Lupa Password — SITERA</title>
    <link rel="icon" type="image/webp" href="{{ asset('sitera/sitera-logo.webp') }}">
    <link rel="stylesheet" href="{{ asset('sitera/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('sitera/login/global.css') }}">
    <link rel="stylesheet" href="{{ asset('sitera/login/style.css') }}">
    <style>
        html, body { height: 100%; }
        body.password-help-page {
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
        .password-help-card {
            position: relative;
            width: min(100%, 440px);
            padding: 26px 28px;
            border-radius: 14px;
            background: #ffffff;
            box-shadow: 0 24px 60px rgba(15, 35, 58, 0.28);
        }
        .modal-return-btn {
            position: absolute;
            top: 18px;
            right: 18px;
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            border: 0;
            border-radius: 999px;
            background: #334155;
            color: #ffffff;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .modal-return-btn:hover {
            background: #1e293b;
        }
        .modal-return-btn:focus-visible {
            outline: 2px solid #3d75aa;
            outline-offset: 2px;
        }
        .modal-return-btn svg {
            width: 15px;
            height: 15px;
            display: block;
        }
        .password-help-kicker {
            display: block;
            margin: 0 40px 6px 0;
            color: #64748b;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .password-help-card h1 {
            margin: 0 40px 8px 0;
            color: #0f172a;
            font-size: 26px;
            line-height: 1.2;
            font-weight: 700;
            letter-spacing: -0.02em;
        }
        .password-help-intro {
            margin: 0 0 18px;
            color: #475569;
            font-size: 12.5px;
            line-height: 1.5;
        }
        .password-help-note {
            margin: 0;
            padding: 14px 16px;
            border: 1px solid #eef2f6;
            border-radius: 10px;
            background: #f8fafc;
            color: #475569;
            font-size: 12px;
            line-height: 1.55;
        }
        .password-help-note strong {
            display: block;
            margin-bottom: 4px;
            color: #2b5b8c;
            font-size: 13px;
            font-weight: 700;
        }
        @media (max-width: 480px) {
            .auth-modal-stage { padding: 16px; }
            .password-help-card { padding: 22px 20px; border-radius: 12px; }
            .password-help-card h1 { font-size: 23px; }
        }
    </style>
</head>
<body class="password-help-page">
    @include('auth.partials.login-backdrop')

    <main class="auth-modal-stage">
        <section class="password-help-card" role="dialog" aria-modal="true" aria-labelledby="password-help-title">
            <a class="modal-return-btn" href="{{ route('login') }}" aria-label="Kembali ke login">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </a>
            <span class="password-help-kicker">PENGATURAN AKUN</span>
            <h1 id="password-help-title">Lupa Password?</h1>
            <p class="password-help-intro">Untuk menjaga keamanan akun, reset password dilakukan oleh Super Admin SITERA.</p>
            <div class="password-help-note">
                <strong>Langkah selanjutnya</strong>
                Silakan hubungi Super Admin SITERA untuk meminta password Anda dikembalikan ke password default.
            </div>
        </section>
    </main>
</body>
</html>

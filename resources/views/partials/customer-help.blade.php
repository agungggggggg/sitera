@once
<style>
.sitera-help-fab {
    position: fixed;
    right: clamp(16px, 2.4vw, 28px);
    bottom: clamp(16px, 2.4vw, 26px);
    z-index: 35;
    display: grid;
    place-items: center;
    width: 50px;
    height: 50px;
    padding: 0;
    border: 2px solid rgba(255, 255, 255, 0.72);
    border-radius: 999px;
    background: linear-gradient(145deg, #3d75aa 0%, #244b78 100%);
    color: #ffffff;
    cursor: pointer;
    box-shadow: 0 10px 24px rgba(17, 41, 70, 0.28), 0 0 0 4px rgba(61, 117, 170, 0.14);
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
    transition: transform 0.18s cubic-bezier(.22,1,.36,1), box-shadow 0.18s ease, opacity 0.18s ease;
}
.sitera-help-fab:hover {
    transform: translateY(-3px) scale(1.06);
    box-shadow: 0 14px 28px rgba(17, 41, 70, 0.36), 0 0 0 5px rgba(61, 117, 170, 0.22);
}
.sitera-help-fab:active {
    transform: translateY(0) scale(0.95);
}
.sitera-help-fab:focus-visible {
    outline: 2px solid #3d75aa;
    outline-offset: 4px;
}
.sitera-help-fab svg {
    width: 26px;
    height: 26px;
    display: block;
}
body.sitera-help-open {
    overflow: hidden;
}
.sitera-help-overlay[hidden] {
    display: none !important;
}
.sitera-help-overlay {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: grid;
    place-items: center;
    padding: 24px 16px;
    background: rgba(15, 25, 38, 0.36);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
    font-family: inherit;
}
.sitera-help-card {
    position: relative;
    width: min(100%, 440px);
    padding: 26px 28px;
    border-radius: 14px;
    background: #ffffff;
    box-shadow: 0 24px 60px rgba(15, 35, 58, 0.28);
    text-align: left;
}
.sitera-help-close {
    position: absolute;
    top: 18px;
    right: 18px;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    padding: 0;
    border: 0;
    border-radius: 999px;
    background: #334155;
    color: #ffffff;
    cursor: pointer;
    touch-action: manipulation;
    transition: background 0.15s ease, transform 0.15s ease;
}
.sitera-help-close:hover {
    background: #1e293b;
    transform: scale(1.08);
}
.sitera-help-close:active {
    transform: scale(0.93);
}
.sitera-help-close:focus-visible {
    outline: 2px solid #3d75aa;
    outline-offset: 2px;
}
.sitera-help-close svg {
    width: 15px;
    height: 15px;
    display: block;
}
.sitera-help-kicker {
    display: block;
    margin: 0 40px 6px 0;
    color: #64748b;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}
.sitera-help-card h2 {
    margin: 0 40px 8px 0;
    color: #0f172a;
    font-size: 26px;
    line-height: 1.2;
    font-weight: 700;
    letter-spacing: -0.02em;
}
.sitera-help-intro {
    margin: 0 0 18px;
    color: #475569;
    font-size: 12.5px;
    line-height: 1.5;
}
.sitera-help-number {
    font-weight: 700;
    color: #0f172a;
    white-space: nowrap;
}
.sitera-help-note {
    padding: 14px 16px;
    border: 1px solid #eef2f6;
    border-radius: 10px;
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    line-height: 1.55;
}
.sitera-help-note strong {
    display: block;
    margin-bottom: 4px;
    color: #2b5b8c;
    font-size: 13px;
    font-weight: 700;
}
@media (max-width: 480px) {
    .sitera-help-fab {
        width: 46px;
        height: 46px;
        right: 14px;
        bottom: 14px;
    }
    .sitera-help-fab svg {
        width: 22px;
        height: 22px;
    }
    .sitera-help-overlay {
        padding: 16px;
    }
    .sitera-help-card {
        padding: 22px 20px;
        border-radius: 12px;
    }
    .sitera-help-card h2 {
        font-size: 23px;
    }
}
</style>

<button class="sitera-help-fab" id="sitera-help-trigger" type="button" aria-label="Pusat Bantuan — Kontak Pelapor" aria-haspopup="dialog" aria-controls="sitera-help-modal" title="Pusat Bantuan">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="9.5"/>
        <path d="M9.4 9.2a2.7 2.7 0 0 1 5.1.9c0 1.8-2.5 2.4-2.5 4"/>
        <circle cx="12" cy="17.2" r="0.9" fill="currentColor" stroke="none"/>
    </svg>
</button>

<div class="sitera-help-overlay" id="sitera-help-modal" role="dialog" aria-modal="true" aria-labelledby="sitera-help-title" hidden>
    <section class="sitera-help-card">
        <button class="sitera-help-close" id="sitera-help-close" type="button" aria-label="Tutup pusat bantuan">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M5 12h14"/>
                <path d="m12 5 7 7-7 7"/>
            </svg>
        </button>
        <span class="sitera-help-kicker">PUSAT BANTUAN</span>
        <h2 id="sitera-help-title">Kontak Pelapor</h2>
        <p class="sitera-help-intro">Jika ada kendala pada sistem website SITERA, Anda dapat menghubungi Super Admin SITERA pada nomor berikut: <span class="sitera-help-number">{{ config('sitera.support_contact', '0812-XXXX-XXXX') }}</span></p>
        <div class="sitera-help-note">
            <strong>Langkah selanjutnya</strong>
            Silakan hubungi Super Admin SITERA untuk melaporkan kendala Anda saat mengoperasikan website SITERA.
        </div>
    </section>
</div>

<script>
(() => {
    const trigger = document.getElementById('sitera-help-trigger');
    const modal = document.getElementById('sitera-help-modal');
    const closeBtn = document.getElementById('sitera-help-close');
    if (!trigger || !modal || !closeBtn) return;

    const openModal = () => {
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        modal.hidden = false;
        document.body.classList.add('sitera-help-open');
        closeBtn.focus();
    };

    const closeModal = () => {
        if (modal.hidden) return;
        modal.hidden = true;
        document.body.classList.remove('sitera-help-open');
        trigger.focus();
    };

    trigger.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });
})();
</script>
@endonce

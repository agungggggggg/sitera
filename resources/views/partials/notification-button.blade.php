@php
    $authUser = auth()->user();
    $unreadCount = $authUser?->unreadNotifications()->count() ?? 0;
    $popupNotifications = $authUser ? $authUser->notifications()->latest()->limit(30)->get() : collect();
    $roleCode = $authUser?->role?->code;
@endphp
<a class="icon-button notification-link" href="{{ route('notifications.index') }}" data-notif-trigger aria-label="Notifikasi" title="Notifikasi" aria-haspopup="dialog" aria-controls="sitera-notif-modal">
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <span class="unread-badge" data-notif-badge @if ($unreadCount < 1) hidden @endif>{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
</a>

@once
<div id="sitera-notif-modal" class="notif-modal" role="dialog" aria-modal="true" aria-labelledby="sitera-notif-title" hidden>
    <div class="notif-modal-card">
        <div class="notif-modal-header">
            <div class="notif-modal-title-wrap">
                <h2 id="sitera-notif-title">NOTIFIKASI PESAN MASUK</h2>
                <span class="notif-unread-pill" data-notif-summary>{{ $unreadCount }} belum dibaca</span>
            </div>
            <button type="button" id="sitera-notif-close" class="notif-modal-close" aria-label="Tutup notifikasi" title="Tutup">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 6l12 12M18 6l-12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </div>
        <div class="notif-modal-list" data-notif-list>
            @forelse ($popupNotifications as $notification)
                @php
                    $reportId = $notification->data['report_id'] ?? null;
                    $openUrl = $notification->data['url'] ?? route('dashboard');
                    if ($reportId) {
                        if ($roleCode === 'verifikator_pusat') {
                            $openUrl = route('verification.show', $reportId);
                        } elseif ($roleCode === 'pimpinan_kementan') {
                            $openUrl = route('monitoring.show', $reportId);
                        }
                    }
                    $isUnread = $notification->read_at === null;
                @endphp
                <article class="notif-row {{ $isUnread ? 'is-unread' : '' }}" data-notif-row>
                    <div class="notif-col-num">
                        <span>{{ $loop->iteration }}</span>
                        @if ($isUnread)
                            <i class="notif-dot" aria-label="Belum dibaca"></i>
                        @endif
                    </div>
                    <div class="notif-col-sender">
                        <strong>{{ strtoupper((string) ($notification->data['title'] ?? 'NOTIFIKASI SITERA')) }}</strong>
                        <small>{{ $notification->data['ticket'] ?? 'SITERA' }}</small>
                    </div>
                    <div class="notif-col-date">
                        <strong>TANGGAL</strong>
                        <small>{{ $notification->created_at?->format('d/m/Y') }}</small>
                        <small>{{ $notification->created_at?->format('H:i') }} WIB</small>
                    </div>
                    <div class="notif-col-message">
                        <p>{{ $notification->data['message'] ?? '' }}</p>
                    </div>
                    <div class="notif-row-actions">
                        <a class="notif-btn notif-btn-open" href="{{ $openUrl }}">Buka</a>
                        @if ($isUnread)
                            <form method="post" action="{{ route('notifications.read', $notification->id) }}" data-notif-read-form>
                                @csrf
                                <button class="notif-btn notif-btn-read" type="submit">Tandai dibaca</button>
                            </form>
                        @else
                            <span class="notif-read-state">Dibaca</span>
                        @endif
                    </div>
                </article>
            @empty
                <div class="notif-empty">Belum ada notifikasi masuk.</div>
            @endforelse
        </div>
    </div>
</div>
<script>
(() => {
    const modal = document.getElementById('sitera-notif-modal');
    const closeBtn = document.getElementById('sitera-notif-close');
    const triggers = document.querySelectorAll('[data-notif-trigger]');
    if (!modal || triggers.length === 0) return;

    let lastTrigger = null;

    const openModal = (trigger) => {
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        lastTrigger = trigger || null;
        modal.hidden = false;
        document.body.classList.add('notif-modal-open');
        closeBtn?.focus();
    };

    const closeModal = () => {
        if (modal.hidden) return;
        modal.hidden = true;
        document.body.classList.remove('notif-modal-open');
        lastTrigger?.focus();
        lastTrigger = null;
    };

    triggers.forEach(trigger => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            openModal(trigger);
        });
    });

    closeBtn?.addEventListener('click', closeModal);
    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });

    const syncUnreadCount = (count) => {
        document.querySelectorAll('[data-notif-badge]').forEach(badge => {
            if (count > 0) {
                badge.textContent = count > 9 ? '9+' : String(count);
                badge.hidden = false;
            } else {
                badge.textContent = '';
                badge.hidden = true;
            }
        });
        document.querySelectorAll('[data-notif-summary]').forEach(el => {
            el.textContent = count + ' belum dibaca';
        });
    };

    modal.querySelectorAll('[data-notif-read-form]').forEach(form => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            const csrfToken = form.querySelector('input[name="_token"]')?.value
                || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || '';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    form.submit();
                    return;
                }
                const data = await response.json();
                const row = form.closest('[data-notif-row]');
                if (row) {
                    row.classList.remove('is-unread');
                    row.querySelector('.notif-dot')?.remove();
                }
                const readBadge = document.createElement('span');
                readBadge.className = 'notif-read-state';
                readBadge.textContent = 'Dibaca';
                form.replaceWith(readBadge);
                if (typeof data.unread_count === 'number') {
                    syncUnreadCount(data.unread_count);
                }
            } catch (_) {
                form.submit();
            }
        });
    });
})();
</script>
@endonce

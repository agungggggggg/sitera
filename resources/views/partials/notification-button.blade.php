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
<div id="sitera-notif-modal" class="notif-modal" role="dialog" aria-modal="true" aria-labelledby="sitera-notif-title" data-notif-poll-url="{{ route('notifications.poll') }}" data-notif-latest-id="{{ $popupNotifications->first()?->id ?? '' }}" data-notif-unread-count="{{ $unreadCount }}" data-csrf-token="{{ csrf_token() }}" hidden>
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
        modal.dataset.notifUnreadCount = String(count);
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

    const listEl = modal.querySelector('[data-notif-list]');
    const pollUrl = modal.dataset.notifPollUrl || '';
    const getCsrfToken = (form) => form?.querySelector('input[name="_token"]')?.value
        || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || modal.dataset.csrfToken
        || '';

    const buildNotifRow = (item) => {
        const article = document.createElement('article');
        article.className = 'notif-row' + (item.is_unread ? ' is-unread' : '');
        article.setAttribute('data-notif-row', '');

        const colNum = document.createElement('div');
        colNum.className = 'notif-col-num';
        if (item.is_unread) {
            const dot = document.createElement('i');
            dot.className = 'notif-dot';
            dot.setAttribute('aria-label', 'Belum dibaca');
            colNum.appendChild(dot);
        }

        const colSender = document.createElement('div');
        colSender.className = 'notif-col-sender';
        const titleEl = document.createElement('strong');
        titleEl.textContent = item.title || 'NOTIFIKASI SITERA';
        const ticketEl = document.createElement('small');
        ticketEl.textContent = item.ticket || 'SITERA';
        colSender.append(titleEl, ticketEl);

        const colDate = document.createElement('div');
        colDate.className = 'notif-col-date';
        const dateLabel = document.createElement('strong');
        dateLabel.textContent = 'TANGGAL';
        const dateVal = document.createElement('small');
        dateVal.textContent = item.date || '';
        const timeVal = document.createElement('small');
        timeVal.textContent = item.time_wib || '';
        colDate.append(dateLabel, dateVal, timeVal);

        const colMsg = document.createElement('div');
        colMsg.className = 'notif-col-message';
        const msgP = document.createElement('p');
        msgP.textContent = item.message || '';
        colMsg.appendChild(msgP);

        const actions = document.createElement('div');
        actions.className = 'notif-row-actions';
        const openLink = document.createElement('a');
        openLink.className = 'notif-btn notif-btn-open';
        openLink.href = item.open_url || '/';
        openLink.textContent = 'Buka';
        actions.appendChild(openLink);

        if (item.is_unread && item.read_url) {
            const readForm = document.createElement('form');
            readForm.method = 'post';
            readForm.action = item.read_url;
            readForm.setAttribute('data-notif-read-form', '');
            const tokenInput = document.createElement('input');
            tokenInput.type = 'hidden';
            tokenInput.name = '_token';
            tokenInput.value = getCsrfToken(null);
            const readBtn = document.createElement('button');
            readBtn.className = 'notif-btn notif-btn-read';
            readBtn.type = 'submit';
            readBtn.textContent = 'Tandai dibaca';
            readForm.append(tokenInput, readBtn);
            actions.appendChild(readForm);
        } else {
            const readState = document.createElement('span');
            readState.className = 'notif-read-state';
            readState.textContent = 'Dibaca';
            actions.appendChild(readState);
        }

        article.append(colNum, colSender, colDate, colMsg, actions);
        return article;
    };

    const renderNotifications = (items) => {
        if (!listEl || !Array.isArray(items)) return;
        listEl.textContent = '';
        if (items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'notif-empty';
            empty.textContent = 'Belum ada notifikasi masuk.';
            listEl.appendChild(empty);
            return;
        }
        items.forEach(item => listEl.appendChild(buildNotifRow(item)));
    };

    modal.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-notif-read-form]');
        if (!form || !modal.contains(form)) return;
        event.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(form),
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

    if (pollUrl) {
        let pollInFlight = false;
        let pollStopped = false;
        let lastPollAt = Date.now();
        let pollTimer = null;

        const stopPolling = () => {
            pollStopped = true;
            if (pollTimer !== null) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
        };

        const pollNotifications = async (forceItems = false) => {
            if (pollStopped || pollInFlight) return;
            if (!forceItems && document.visibilityState !== 'visible') return;
            pollInFlight = true;
            lastPollAt = Date.now();

            try {
                const url = forceItems ? pollUrl + '?include_items=1' : pollUrl;
                const response = await fetch(url, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (response.status === 401 || response.status === 403) {
                    stopPolling();
                    if (response.status === 401) {
                        try {
                            const errData = await response.json();
                            if (errData?.session_replaced && errData?.redirect_url) {
                                window.location.assign(errData.redirect_url);
                            }
                        } catch (_) {
                            // Ignore non-JSON error bodies.
                        }
                    }
                    return;
                }
                if (!response.ok) return;

                const data = await response.json();
                const nextUnread = Number(data.unread_count ?? 0);
                const nextLatest = String(data.latest_id ?? '');
                const prevUnread = Number(modal.dataset.notifUnreadCount ?? 0);
                const prevLatest = String(modal.dataset.notifLatestId ?? '');
                const changed = nextUnread !== prevUnread || nextLatest !== prevLatest;

                if (Array.isArray(data.items)) {
                    renderNotifications(data.items);
                    modal.dataset.notifLatestId = nextLatest;
                    syncUnreadCount(nextUnread);
                } else if (changed) {
                    modal.dataset.notifLatestId = nextLatest;
                    syncUnreadCount(nextUnread);
                    const detailRes = await fetch(pollUrl + '?include_items=1', {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        cache: 'no-store',
                    });
                    if (detailRes.ok) {
                        const detailData = await detailRes.json();
                        if (Array.isArray(detailData.items)) {
                            renderNotifications(detailData.items);
                        }
                        if (typeof detailData.unread_count === 'number') {
                            syncUnreadCount(detailData.unread_count);
                        }
                    }
                }
            } catch (_) {
                // Transient offline/network error; retry on next interval.
            } finally {
                pollInFlight = false;
            }
        };

        triggers.forEach(trigger => {
            trigger.addEventListener('click', () => {
                if (Date.now() - lastPollAt > 5000) {
                    pollNotifications(true);
                }
            });
        });

        pollTimer = setInterval(() => pollNotifications(false), 30000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible' && Date.now() - lastPollAt > 5000) {
                pollNotifications(false);
            }
        });
    }
})();
</script>
@endonce

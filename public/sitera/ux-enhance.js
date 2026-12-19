(() => {
  'use strict';

  const reduceMotion = typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* 1. Sticky header depth & floating Back-to-Top button */
  const backTopBtn = document.createElement('button');
  backTopBtn.type = 'button';
  backTopBtn.className = 'sitera-back-top';
  backTopBtn.setAttribute('aria-label', 'Kembali ke atas');
  backTopBtn.setAttribute('title', 'Kembali ke atas');
  backTopBtn.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  document.body.appendChild(backTopBtn);
  backTopBtn.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
  });

  const syncScrollHeader = () => {
    const y = window.scrollY || window.pageYOffset || 0;
    document.body.classList.toggle('is-scrolled', y > 8);
    backTopBtn.classList.toggle('is-visible', y > 360);
  };
  syncScrollHeader();
  window.addEventListener('scroll', syncScrollHeader, { passive: true });

  /* 2. Subtle KPI count-up for pure integers */
  if (!reduceMotion && typeof window.requestAnimationFrame === 'function') {
    const numFormat = new Intl.NumberFormat('id-ID');
    document.querySelectorAll('.metric-value, .cpcl-donut-center strong').forEach((el) => {
      const raw = (el.textContent || '').trim();
      if (!/^\d{1,3}(\.\d{3})*$|^\d+$/.test(raw)) return;
      const target = Number(raw.replace(/\./g, ''));
      if (!Number.isFinite(target) || target < 4 || target > 999999) return;
      const usesDots = raw.includes('.');
      const duration = Math.min(460, Math.max(240, 180 + target * 6));
      let start = null;
      const step = (now) => {
        if (start === null) start = now;
        const progress = Math.max(0, Math.min(1, (now - start) / duration));
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = Math.round(target * (0.45 + 0.55 * eased));
        el.textContent = usesDots ? numFormat.format(value) : String(value);
        if (progress < 1) {
          requestAnimationFrame(step);
        } else {
          el.textContent = raw;
        }
      };
      requestAnimationFrame(step);
    });
  }

  /* 3. Click-to-copy report ticket IDs with floating toast */
  let toastTimer = null;
  const showToast = (message) => {
    let toast = document.querySelector('.sitera-ux-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'sitera-ux-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.classList.remove('is-visible');
    }, 2000);
  };

  const copyText = async (text) => {
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      await navigator.clipboard.writeText(text);
      return true;
    }
    const helper = document.createElement('textarea');
    helper.value = text;
    helper.setAttribute('readonly', '');
    helper.style.position = 'fixed';
    helper.style.opacity = '0';
    document.body.appendChild(helper);
    helper.select();
    const ok = document.execCommand('copy');
    document.body.removeChild(helper);
    return ok;
  };

  document.querySelectorAll('.ticket').forEach((ticketEl) => {
    if (ticketEl.closest('a, button')) return;
    const text = (ticketEl.textContent || '').trim();
    if (!text) return;
    ticketEl.classList.add('is-copyable');
    ticketEl.setAttribute('title', 'Klik untuk menyalin ID laporan');
    ticketEl.addEventListener('click', () => {
      copyText(text)
        .then(() => showToast(`ID ${text} disalin`))
        .catch(() => {});
    });
  });

  /* 4. Dropzone drag-and-drop highlight */
  document.querySelectorAll('.dropzone').forEach((zone) => {
    ['dragenter', 'dragover'].forEach((evt) => {
      zone.addEventListener(evt, () => zone.classList.add('is-dragover'));
    });
    ['dragleave', 'drop'].forEach((evt) => {
      zone.addEventListener(evt, () => zone.classList.remove('is-dragover'));
    });
  });

  /* 5. Top progress bar on internal page transitions & non-export submits */
  const ensureProgressBar = () => {
    let bar = document.getElementById('sitera-progress-bar');
    if (!bar) {
      bar = document.createElement('div');
      bar.id = 'sitera-progress-bar';
      document.body.appendChild(bar);
    }
    return bar;
  };

  const startProgress = () => {
    if (reduceMotion) return;
    const bar = ensureProgressBar();
    bar.classList.add('is-active');
    bar.style.width = '32%';
    requestAnimationFrame(() => {
      bar.style.width = '76%';
    });
  };

  const clearProgress = () => {
    const bar = document.getElementById('sitera-progress-bar');
    if (bar) {
      bar.classList.remove('is-active');
      bar.style.width = '0%';
    }
    document.querySelectorAll('.btn.is-loading').forEach((btn) => btn.classList.remove('is-loading'));
  };

  window.addEventListener('pageshow', clearProgress);

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link) return;
    if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-export-modal-trigger')) return;
    const href = link.getAttribute('href') || '';
    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
    if (href.includes('/ekspor') || href.includes('/download') || href.includes('/unduh')) return;
    try {
      const targetUrl = new URL(href, window.location.origin);
      if (targetUrl.origin !== window.location.origin) return;
    } catch (_) {
      return;
    }
    startProgress();
  });

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form || event.defaultPrevented) return;
    const action = form.getAttribute('action') || '';
    if (action.includes('/ekspor')) return;
    startProgress();
    const method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method === 'post' && event.submitter && event.submitter.classList.contains('btn')) {
      event.submitter.classList.add('is-loading');
    }
  });

  /* 6. Horizontal table overflow visual cue */
  const syncTableOverflow = () => {
    document.querySelectorAll('.table-wrap').forEach((wrap) => {
      const hasOverflow = wrap.scrollWidth - wrap.clientWidth > 4;
      wrap.classList.toggle('has-overflow', hasOverflow);
      const atEnd = wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 4;
      wrap.classList.toggle('is-scrolled-end', atEnd);
    });
  };
  document.querySelectorAll('.table-wrap').forEach((wrap) => {
    wrap.addEventListener('scroll', () => {
      const atEnd = wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 4;
      wrap.classList.toggle('is-scrolled-end', atEnd);
    }, { passive: true });
  });
  syncTableOverflow();
  window.addEventListener('resize', syncTableOverflow, { passive: true });
})();

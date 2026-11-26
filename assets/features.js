(() => {
  'use strict';

  // Accessible photo/video lightbox. The original files remain behind the
  // manager-only /file endpoint; the modal never exposes the storage path.
  const dialog = document.getElementById('media-dialog');
  const buttons = [...document.querySelectorAll('[data-media-src]')];
  if (dialog && buttons.length && typeof dialog.showModal === 'function') {
    const container = document.getElementById('media-content');
    const name = document.getElementById('media-name');
    const count = document.getElementById('media-count');
    const download = document.getElementById('media-download');
    const prev = document.getElementById('media-prev');
    const next = document.getElementById('media-next');
    let current = 0;
    function display(index) {
      current = (index + buttons.length) % buttons.length;
      const button = buttons[current];
      const mime = button.dataset.mediaMime || '';
      const media = document.createElement(mime.startsWith('video/') ? 'video' : 'img');
      media.src = button.dataset.mediaSrc;
      if (media.tagName === 'VIDEO') {
        media.controls = true;
        media.preload = 'metadata';
        media.playsInline = true;
      } else {
        media.alt = button.dataset.mediaName || 'Изображение';
      }
      // Replacing the video element also stops any ongoing playback.
      container.replaceChildren(media);
      name.textContent = button.dataset.mediaName || 'Вложение';
      count.textContent = `Файл ${current + 1} из ${buttons.length}`;
      download.href = button.dataset.mediaDownload || '#';
      prev.hidden = next.hidden = buttons.length <= 1;
    }
    buttons.forEach((button, index) => button.addEventListener('click', () => {
      display(index);
      dialog.showModal();
    }));
    prev?.addEventListener('click', () => display(current - 1));
    next?.addEventListener('click', () => display(current + 1));
    document.getElementById('media-close')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => container.replaceChildren());
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    document.addEventListener('keydown', (event) => {
      if (!dialog.open || document.activeElement?.tagName === 'VIDEO') return;
      if (event.key === 'ArrowLeft') { event.preventDefault(); display(current - 1); }
      if (event.key === 'ArrowRight') { event.preventDefault(); display(current + 1); }
    });
  }

  // New-bug watcher: keep polling in background tabs. Browsers may throttle
  // timers, so a minimized window can receive alerts later than an active one.
  const soundToggle = document.querySelector('[data-sound-toggle]');
  if (soundToggle) {
    const notifyUrl = soundToggle.dataset.url;
    const popup = document.getElementById('bug-alert-live');
    let enabled = false;
    try { enabled = localStorage.getItem('bugboard-sound') === '1'; } catch (_) { /* storage disabled */ }
    let audio = null;
    let lastId = null;
    let busy = false;
    const cursorKey = 'bugboard-alert-cursor-v17';
    const claimedKey = 'bugboard-alert-claimed-v17';
    try {
      const cursor = JSON.parse(localStorage.getItem(cursorKey) || 'null');
      if (cursor && Date.now() - cursor.time < 4 * 3600000 && Number.isSafeInteger(cursor.id)) {
        lastId = cursor.id;
      }
    } catch (_) { /* private mode */ }
    const updateButton = () => {
      soundToggle.classList.toggle('is-on', enabled);
      soundToggle.textContent = enabled ? '♫' : '♪';
      soundToggle.title = enabled ? 'Выключить уведомления о новых багах' : 'Включить звук и уведомления о новых багах';
      soundToggle.setAttribute('aria-label', soundToggle.title);
      soundToggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
    };
    const unlockAudio = async () => {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return false;
      audio ||= new Ctx();
      if (audio.state === 'suspended') await audio.resume();
      return audio.state === 'running';
    };
    const ring = async () => {
      try { if (!(await unlockAudio())) return; } catch (_) { return; }
      const now = audio.currentTime;
      [0, 0.16].forEach((delay, i) => {
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = i === 0 ? 660 : 880;
        gain.gain.setValueAtTime(0.0001, now + delay);
        gain.gain.exponentialRampToValueAtTime(0.085, now + delay + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + delay + 0.13);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(now + delay);
        oscillator.stop(now + delay + 0.14);
      });
    };
    const showNotification = (items) => {
      if (!popup || !items.length) return;
      popup.replaceChildren();
      const link = document.createElement('a');
      link.href = items[0].url;
      link.textContent = items.length === 1 ? 'Новый баг: ' + items[0].title : 'Появились новые баги · открыть последний →';
      popup.appendChild(link);
      popup.classList.add('visible');
      window.setTimeout(() => popup.classList.remove('visible'), 7500);
    };
    const claimAlert = (id) => {
      // Keep several tabs from all sounding for the same report in normal use.
      try {
        const claimed = JSON.parse(localStorage.getItem(claimedKey) || 'null');
        if (claimed && Number.isSafeInteger(claimed.id) && claimed.id >= id) return false;
        localStorage.setItem(claimedKey, JSON.stringify({id, time:Date.now()}));
      } catch (_) { /* no cross-tab storage; continue locally */ }
      return true;
    };
    const systemNotification = (items) => {
      if (!document.hidden || !('Notification' in window) || Notification.permission !== 'granted') return;
      try {
        const first = items[0];
        const notification = new Notification(items.length > 1 ? `Новых багов: ${items.length}` : 'Новый баг · BugBoard', {
          body: items.length > 1 ? `Последний: ${first.title}` : first.title,
          tag: 'bugboard-report-' + first.id,
        });
        notification.onclick = () => { window.focus(); window.location.assign(first.url); notification.close(); };
        window.setTimeout(() => notification.close(), 15000);
      } catch (_) { /* OS/browser notifications disabled */ }
    };
    const check = async () => {
      if (busy) return;
      busy = true;
      try {
        const url = new URL(notifyUrl, location.origin);
        if (lastId !== null) url.searchParams.set('since', String(lastId));
        const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store'});
        if (!response.ok) return;
        const data = await response.json();
        const latest = Number(data.latest);
        if (!Number.isSafeInteger(latest) || latest < 0) return;
        if (lastId !== null && latest > lastId && Array.isArray(data.items) && data.items.length) {
          if (!document.hidden) showNotification(data.items);
          if (enabled && claimAlert(latest)) { void ring(); systemNotification(data.items); }
        }
        lastId = Math.max(lastId ?? 0, latest);
        try {
          const stored = JSON.parse(localStorage.getItem(cursorKey) || 'null');
          localStorage.setItem(cursorKey, JSON.stringify({id:Math.max(lastId,stored?.id || 0),time:Date.now()}));
        } catch (_) { /* private mode */ }
      } catch (_) { /* interrupted connection; retry later */ }
      finally { busy = false; }
    };
    soundToggle.addEventListener('click', async () => {
      enabled = !enabled;
      if (enabled) {
        // Start unlocking during the click itself; awaiting the permission
        // dialog first can consume the browser's transient user activation.
        const unlocking = unlockAudio();
        // Permission must be requested from a user gesture. Audio does not
        // require this permission; it controls OS notifications only.
        if ('Notification' in window && Notification.permission === 'default') {
          try { await Notification.requestPermission(); } catch (_) { /* ignored */ }
        }
        try { await unlocking; void ring(); } catch (_) { /* audio may remain blocked */ }
      }
      try { localStorage.setItem('bugboard-sound', enabled ? '1' : '0'); } catch (_) {}
      updateButton();
    });
    // Browsers can suspend a fresh AudioContext after navigation until a user
    // gesture. An already-open, unlocked background tab continues playing.
    if (enabled) { void unlockAudio().catch(() => {}); }
    document.addEventListener('pointerdown', () => { if (enabled) void unlockAudio().catch(() => {}); });
    document.addEventListener('keydown', () => { if (enabled) void unlockAudio().catch(() => {}); });
    updateButton();
    check();
    window.setInterval(check, 15000);
    document.addEventListener('visibilitychange', check);
    window.addEventListener('focus', check);
  }

  document.querySelectorAll('[data-confirm-report-delete]').forEach(button => {
    button.addEventListener('click', event => {
      const title = button.dataset.confirmReportDelete || 'обращение';
      if (!window.confirm(`Безвозвратно удалить «${title}» вместе с вложениями и историей?\nВосстановить это действие нельзя.`)) {
        event.preventDefault();
      }
    });
  });

  // Kanban: desktop drag/drop, touch pointer dragging and an accessible
  // status selector all share the same CSRF-protected server action.
  const board = document.querySelector('[data-board]');
  if (board) {
    let dragging = null;
    let saving = false;
    const columns = [...board.querySelectorAll('[data-column]')];
    const recount = () => columns.forEach(col => {
      const cards = [...col.querySelectorAll('[data-task-id]')];
      col.querySelector('.kanban-count').textContent = String(cards.length);
      const empty = col.querySelector('.kanban-empty');
      if (empty) empty.hidden = cards.length !== 0;
    });
    const request = async fields => {
      const form = new FormData();
      form.set('csrf', board.dataset.csrf);
      for (const [key, value] of Object.entries(fields)) form.set(key, value);
      const response = await fetch(board.dataset.action, {
        method: 'POST', body: form, credentials: 'same-origin',
        headers: {'X-Requested-With': 'XMLHttpRequest'}
      });
      if (!response.ok) throw Error(`HTTP ${response.status}`);
      const data = await response.json();
      if (data.ok !== true) throw Error('Сервер не подтвердил действие');
      return data;
    };
    const move = async (card, target) => {
      if (!card || !target || saving) return false;
      const original = card.parentElement;
      if (original === target) return true;
      const next = card.nextSibling;
      const oldStatus = original.dataset.dropTarget;
      const newStatus = target.dataset.dropTarget;
      if (!newStatus) return false;
      saving = true;
      target.prepend(card);
      const selector = card.querySelector('[data-move-select]');
      if (selector) selector.value = newStatus;
      recount();
      try {
        await request({action:'task_move', id:card.dataset.taskId, status:newStatus});
        return true;
      } catch (error) {
        original.insertBefore(card, next?.parentNode === original ? next : null);
        if (selector) selector.value = oldStatus;
        recount();
        window.alert('Не удалось переместить задачу. Проверьте подключение и повторите попытку.');
        return false;
      } finally { saving = false; }
    };
    // A change of column also works without touch drag precision and is
    // available to keyboard/screen-reader users.
    board.querySelectorAll('[data-move-select]').forEach(select => {
      select.addEventListener('change', () => {
        const card = select.closest('[data-task-id]');
        const target = board.querySelector('[data-drop-target="' + select.value + '"]');
        if (saving) { select.value = card.parentElement.dataset.dropTarget; return; }
        void move(card, target);
      });
    });
    board.querySelectorAll('[data-task-delete]').forEach(button => {
      button.addEventListener('click', async () => {
        const card = button.closest('[data-task-id]');
        if (!card || saving) return;
        const title = card.querySelector('.kanban-card-title')?.textContent?.trim() || 'задачу';
        if (!window.confirm(`Удалить «${title}» навсегда?\nСвязанный репорт или предложение останутся.`)) return;
        saving = true;
        button.disabled = true;
        try {
          await request({action:'task_delete', id:card.dataset.taskId, confirm_delete:'1'});
          card.remove();
          recount();
          const heading = board.closest('.main-content')?.querySelector('.count-heading');
          if (heading) heading.textContent = String(Math.max(0, Number(heading.textContent) - 1));
        } catch (error) {
          window.alert('Не удалось удалить задачу. Попробуйте ещё раз.');
          button.disabled = false;
        } finally { saving = false; }
      });
    });
    // Native HTML5 dragging for desktop mice.
    board.querySelectorAll('[data-task-id]').forEach(card => {
      card.addEventListener('dragstart', event => {
        if (saving || event.target.closest('a, select, [data-task-delete]')) { event.preventDefault(); return; }
        dragging = card;
        card.classList.add('dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.taskId);
      });
      card.addEventListener('dragend', () => {
        card.classList.remove('dragging'); dragging = null;
        board.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over'));
      });
    });
    columns.forEach(column => {
      const target = column.querySelector('[data-drop-target]');
      column.addEventListener('dragover', event => {
        if (dragging && !saving) {
          event.preventDefault();
          event.dataTransfer.dropEffect = 'move';
          target.classList.add('drag-over');
        }
      });
      column.addEventListener('dragleave', event => {
        if (!column.contains(event.relatedTarget)) target.classList.remove('drag-over');
      });
      column.addEventListener('drop', event => {
        event.preventDefault();
        target.classList.remove('drag-over');
        if (dragging && !saving) void move(dragging, target);
      });
    });
    // Mobile Safari/Chromium do not support HTML5 dragging consistently.
    // Drag from the handle using Pointer Events, auto-scrolling the wide board
    // horizontally when a finger reaches its left or right edge.
    board.querySelectorAll('[data-touch-drag]').forEach(handle => {
      let active = null;
      let target = null;
      const hoveredTarget = (x, y) => document.elementFromPoint(x, y)?.closest('[data-column]')?.querySelector('[data-drop-target]') || null;
      const highlight = next => {
        if (target === next) return;
        target?.classList.remove('drag-over');
        target = next;
        target?.classList.add('drag-over');
      };
      const reposition = () => {
        if (!active) return;
        active.ghost.style.left = `${active.x + 13}px`;
        active.ghost.style.top = `${active.y - 19}px`;
        highlight(hoveredTarget(active.x, active.y));
      };
      const scrollTick = () => {
        if (!active) return;
        const rect = board.getBoundingClientRect();
        const margin = 65;
        let amount = 0;
        if (active.x < rect.left + margin) amount = -Math.min(18, (rect.left + margin - active.x) * .33);
        if (active.x > rect.right - margin) amount = Math.min(18, (active.x - (rect.right - margin)) * .33);
        if (amount !== 0) { board.scrollLeft += amount; reposition(); }
        active.frame = requestAnimationFrame(scrollTick);
      };
      const reset = () => {
        if (!active) return;
        cancelAnimationFrame(active.frame);
        active.ghost.remove();
        active.card.classList.remove('dragging');
        board.classList.remove('is-pointer-dragging');
        highlight(null);
        active = null;
      };
      handle.addEventListener('pointerdown', event => {
        if (event.pointerType === 'mouse' || saving || active || event.button !== 0) return;
        const card = handle.closest('[data-task-id]');
        if (!card) return;
        event.preventDefault();
        const ghost = document.createElement('div');
        ghost.className = 'kanban-drag-ghost';
        ghost.textContent = card.querySelector('.kanban-card-title')?.textContent || 'Задача';
        document.body.append(ghost);
        active = {pointerId:event.pointerId, card, ghost, x:event.clientX, y:event.clientY, frame:0};
        card.classList.add('dragging');
        board.classList.add('is-pointer-dragging');
        handle.setPointerCapture(event.pointerId);
        reposition();
        active.frame = requestAnimationFrame(scrollTick);
      });
      handle.addEventListener('pointermove', event => {
        if (!active || event.pointerId !== active.pointerId) return;
        event.preventDefault();
        active.x = event.clientX; active.y = event.clientY;
        reposition();
      });
      handle.addEventListener('pointerup', event => {
        if (!active || event.pointerId !== active.pointerId) return;
        const card = active.card;
        const destination = hoveredTarget(event.clientX, event.clientY);
        reset();
        if (destination) void move(card, destination);
      });
      handle.addEventListener('pointercancel', reset);
      handle.addEventListener('lostpointercapture', reset);
    });
    recount();
  }
})();

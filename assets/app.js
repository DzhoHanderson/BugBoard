(() => {
  'use strict';
  const theme = document.getElementById('theme-control');
  const system = window.matchMedia('(prefers-color-scheme: dark)');
  // theme-init.js already applied the choice synchronously before CSS.
  let preference = document.documentElement.dataset.themePreference || 'system';
  const applyTheme = (value) => {
    preference = value;
    document.documentElement.dataset.themePreference = value;
    document.documentElement.dataset.theme = value === 'system' ? (system.matches ? 'dark' : 'light') : value;
    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.content = document.documentElement.dataset.theme === 'dark' ? '#10141d' : '#f7f8fb';
  };
  if (theme) theme.value = preference;
  system.addEventListener?.('change', () => { if (preference === 'system') applyTheme('system'); });
  theme?.addEventListener('change', async (event) => {
    const next = event.target.value;
    if (!['system','light','dark'].includes(next)) return;
    applyTheme(next);
    try { localStorage.setItem('bugboard-theme', next); } catch (_) {}
    document.cookie = 'BUGBOARD_THEME=' + encodeURIComponent(next) + '; Max-Age=31536000; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    if (theme.dataset.auth === '1') {
      const data = new FormData(); data.set('csrf', theme.dataset.csrf); data.set('action', 'theme'); data.set('theme', next);
      try { await fetch(theme.formAction || document.documentElement.dataset.basePath + '/', { method: 'POST', body: data, credentials: 'same-origin' }); } catch (_) { /* keep device preference */ }
    }
  });
  const accentPicker = document.getElementById('accent-color');
  accentPicker?.addEventListener('input', () => {
    const hex = accentPicker.value;
    document.documentElement.style.setProperty('--accent', hex);
    const channels = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255)
      .map(c => c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
    const lum = channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
    document.documentElement.style.setProperty('--accent-ink', lum > .179 ? '#111827' : '#ffffff');
    document.documentElement.style.setProperty('--accent-hover', `color-mix(in srgb, ${hex} 82%, black)`);
    document.documentElement.style.setProperty('--accent-wash', `color-mix(in srgb, ${hex} 12%, transparent)`);
    const output = document.getElementById('accent-value');
    if (output) output.textContent = hex;
  });
  document.querySelectorAll('[data-sidebar-toggle]').forEach(el => el.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));
  document.querySelectorAll('[data-copy]').forEach(el => el.addEventListener('click', async () => {
    const field = document.getElementById(el.dataset.copy);
    if (!field) return;
    try { await navigator.clipboard.writeText(new URL(field.value, location.href).href); el.textContent = 'Скопировано ✓'; }
    catch (_) { field.select(); document.execCommand('copy'); el.textContent = 'Скопировано ✓'; }
  }));
  document.querySelectorAll('[data-utc]').forEach(el => {
    const dt = new Date(el.dataset.utc);
    if (!Number.isNaN(dt.valueOf())) {
      el.textContent = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeStyle: 'short' }).format(dt);
      el.title = 'Местное время (часовой пояс вашего устройства)';
    }
  });
  const occurred = document.getElementById('occurred-at');
  if (occurred) {
    const date = new Date();
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    occurred.value = local.toISOString().slice(0,16);
    const offset = document.getElementById('tz-offset');
    if (offset) offset.value = String(date.getTimezoneOffset());
  }
  const fileInput = document.getElementById('attachments');
  const fileDrop = document.getElementById('file-drop');
  const fileList = document.getElementById('file-list');
  if (fileInput && fileList) {
    // The browser replaces input.files after every picker selection. Keep the
    // accumulated selection in memory and sync the actual form input using DataTransfer.
    let selectedFiles = [];
    const maxFiles = 8;
    const maxFileSize = 100 * 1024 * 1024;
    const maxTotalSize = 300 * 1024 * 1024;
    const feedback = document.createElement('p');
    feedback.className = 'file-feedback';
    feedback.setAttribute('role', 'status');
    fileList.insertAdjacentElement('afterend', feedback);
    const identity = file => `${file.name}\u0000${file.size}\u0000${file.lastModified}`;
    const syncFiles = () => {
      const transfer = new DataTransfer();
      selectedFiles.forEach(file => transfer.items.add(file));
      fileInput.files = transfer.files;
    };
    const renderFiles = () => {
      fileList.replaceChildren();
      selectedFiles.forEach((file, index) => {
        const chip = document.createElement('span');
        chip.className = 'file-chip';
        const name = document.createElement('span');
        name.textContent = '▤ ' + file.name + ' · ' + (file.size / 1048576).toFixed(1) + ' МБ';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'file-remove';
        remove.textContent = '×';
        remove.setAttribute('aria-label', 'Удалить ' + file.name);
        remove.addEventListener('click', () => {
          selectedFiles.splice(index, 1);
          syncFiles();
          feedback.textContent = '';
          renderFiles();
        });
        chip.append(name, remove);
        fileList.appendChild(chip);
      });
    };
    const addFiles = incoming => {
      const known = new Set(selectedFiles.map(identity));
      let totalSize = selectedFiles.reduce((sum, file) => sum + file.size, 0);
      const warnings = [];
      for (const file of Array.from(incoming || [])) {
        const key = identity(file);
        if (known.has(key)) continue;
        if (selectedFiles.length >= maxFiles) { warnings.push('Можно прикрепить максимум 8 файлов.'); break; }
        if (file.size > maxFileSize) { warnings.push('Файл «' + file.name + '» больше 100 МБ.'); continue; }
        if (totalSize + file.size > maxTotalSize) { warnings.push('Суммарный размер файлов не должен превышать 300 МБ.'); continue; }
        selectedFiles.push(file);
        known.add(key);
        totalSize += file.size;
      }
      syncFiles();
      renderFiles();
      feedback.textContent = [...new Set(warnings)].join(' ');
    };
    // Preserve old files when the user reopens the picker or drops another batch.
    fileInput.addEventListener('change', () => addFiles(fileInput.files));
    if (fileDrop) {
      ['dragover', 'dragenter'].forEach(type => fileDrop.addEventListener(type, event => {
        event.preventDefault(); fileDrop.classList.add('is-dragging');
      }));
      ['dragleave', 'drop'].forEach(type => fileDrop.addEventListener(type, event => {
        event.preventDefault(); fileDrop.classList.remove('is-dragging');
      }));
      fileDrop.addEventListener('drop', event => {
        if (event.dataTransfer?.files) addFiles(event.dataTransfer.files);
      });
    }
  }
  const dbRadios = [...document.querySelectorAll('input[name="db_driver"]')];
  const mysqlFields = document.getElementById('mysql-fields');
  const sqliteNotice = document.querySelector('.db-sqlite-notice');
  const updateDbChoice = () => {
    const mysql = dbRadios.some(r => r.checked && r.value === 'mysql');
    if (mysqlFields) {
      mysqlFields.hidden = !mysql;
      mysqlFields.querySelectorAll('input:not([type=hidden])').forEach(input => {
        input.disabled = !mysql;
        input.required = mysql && input.name !== 'db_pass';
      });
    }
    if (sqliteNotice) sqliteNotice.hidden = mysql;
  };
  dbRadios.forEach(radio => radio.addEventListener('change', updateDbChoice));
  if (dbRadios.length) updateDbChoice();
  const all = document.querySelector('[data-check-all]');
  const checks = [...document.querySelectorAll('.row-check')];
  const selected = document.getElementById('selected-count');
  const updateChecks = () => { if (selected) selected.textContent = 'Выбрано: ' + checks.filter(el => el.checked).length; };
  all?.addEventListener('change', () => { checks.forEach(el => { el.checked = all.checked; }); updateChecks(); });
  checks.forEach(el => el.addEventListener('change', updateChecks));
  const trackForm = document.getElementById('track-form');
  trackForm?.addEventListener('submit', event => {
    event.preventDefault();
    const value = document.getElementById('track-url')?.value;
    try { const link = new URL(value); if (link.origin !== location.origin || !(/\/track\/?$/.test(link.pathname) || (link.pathname.endsWith('/index.php') && link.searchParams.get('p') === 'track')) || !link.searchParams.get('key')) throw Error(); location.href = link.href; }
    catch (_) { alert('Вставьте полную ссылку на отслеживание, полученную после отправки.'); }
  });
})();

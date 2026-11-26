/* Apply saved theme before the blocking stylesheet loads. CSP-safe external script. */
(function () {
  'use strict';
  var root = document.documentElement;
  var chosen = root.dataset.themePreference || 'system';
  var cookieSet = root.dataset.themeCookie === '1';
  if (!cookieSet) {
    try {
      var local = localStorage.getItem('bugboard-theme');
      if (local === 'light' || local === 'dark' || local === 'system') chosen = local;
    } catch (_) {}
  }
  if (chosen !== 'light' && chosen !== 'dark') chosen = 'system';
  root.dataset.themePreference = chosen;
  var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  root.dataset.theme = chosen === 'system' ? (dark ? 'dark' : 'light') : chosen;
}());

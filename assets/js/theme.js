/**
 * Persisted Light / Dark theme controller (SRS Section 15.4).
 * Applies saved preference immediately to prevent flash of wrong theme.
 */
(function () {
  var STORAGE_KEY = 'amgs_theme';
  var root = document.documentElement;

  function preferredTheme() {
    try {
      var saved = localStorage.getItem(STORAGE_KEY);
      if (saved === 'dark' || saved === 'light') return saved;
    } catch (e) {}
    var attr = root.getAttribute('data-user-theme');
    if (attr === 'dark' || attr === 'light') return attr;
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      return 'dark';
    }
    return 'light';
  }

  function applyTheme(theme) {
    if (theme === 'dark') {
      root.classList.add('dark');
    } else {
      root.classList.remove('dark');
    }
    document.querySelectorAll('[data-theme-icon="sun"]').forEach(function (el) {
      el.classList.toggle('hidden', theme !== 'dark');
    });
    document.querySelectorAll('[data-theme-icon="moon"]').forEach(function (el) {
      el.classList.toggle('hidden', theme === 'dark');
    });
  }

  applyTheme(preferredTheme());

  window.toggleAmgsTheme = function () {
    var next = root.classList.contains('dark') ? 'light' : 'dark';
    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch (e) {}
    applyTheme(next);

    // Persist on authenticated account if endpoint provided
    var endpoint = root.getAttribute('data-theme-endpoint');
    var csrf = root.getAttribute('data-csrf');
    if (endpoint && csrf) {
      fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrf
        },
        body: JSON.stringify({ theme: next })
      }).catch(function () {});
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(root.classList.contains('dark') ? 'dark' : 'light');
  });
})();

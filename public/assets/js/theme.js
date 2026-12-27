/**
 * Instant, no-refresh Light / Dark mode switch with smooth CSS transition.
 */
(function () {
  const btn = document.getElementById('btnThemeToggle');
  if (!btn) return;

  const root = document.documentElement;
  let timer = null;

  function syncButton() {
    const isDark = root.getAttribute('data-bs-theme') === 'dark';
    btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
  }

  btn.addEventListener('click', () => {
    const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';

    // Enable smooth color transition only during the switch
    root.classList.add('sf-theme-transition');
    root.setAttribute('data-bs-theme', next);
    try {
      localStorage.setItem('sf_theme', next);
    } catch (e) {}

    syncButton();

    if (timer) clearTimeout(timer);
    timer = setTimeout(() => {
      root.classList.remove('sf-theme-transition');
    }, 320);
  });

  syncButton();
})();

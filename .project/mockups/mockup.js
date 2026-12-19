// Vereinshafen mockups: theme follows the system setting; the toggle in the
// top bar overrides it for this browser. Nothing else is scripted.
(function () {
  var KEY = 'vereinshafen-mockup-theme';
  var system = window.matchMedia('(prefers-color-scheme: dark)');

  function stored() {
    try { return localStorage.getItem(KEY); } catch (e) { return null; }
  }
  function apply() {
    var theme = stored() || (system.matches ? 'dark' : 'light');
    document.documentElement.setAttribute('data-bs-theme', theme);
  }

  apply();
  system.addEventListener('change', apply);

  document.addEventListener('click', function (event) {
    if (!event.target.closest('[data-theme-toggle]')) { return; }
    var next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem(KEY, next); } catch (e) { /* private mode */ }
    document.documentElement.setAttribute('data-bs-theme', next);
  });
})();

// The theme follows the system setting; the toggle (data-theme-toggle)
// overrides it for this browser.
const KEY = 'vereinshafen-theme';
const system = window.matchMedia('(prefers-color-scheme: dark)');

function stored() {
    try {
        return localStorage.getItem(KEY);
    } catch (e) {
        return null;
    }
}

function apply() {
    document.documentElement.setAttribute('data-bs-theme', stored() || (system.matches ? 'dark' : 'light'));
}

apply();
system.addEventListener('change', apply);

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-theme-toggle]')) {
        return;
    }
    const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    try {
        localStorage.setItem(KEY, next);
    } catch (e) {
        // private mode: the choice lasts until the page is left
    }
    document.documentElement.setAttribute('data-bs-theme', next);
});

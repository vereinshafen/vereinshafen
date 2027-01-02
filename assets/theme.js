const query = window.matchMedia('(prefers-color-scheme: dark)');
const chosen = document.currentScript.dataset.theme;

function setTheme() {
    if (chosen === 'dark' || (chosen !== 'light' && query.matches)) {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
    } else {
        document.documentElement.removeAttribute('data-bs-theme');
    }
}

setTheme();
query.addEventListener('change', setTheme);

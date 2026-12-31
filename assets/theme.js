const query = window.matchMedia('(prefers-color-scheme: dark)');

function setTheme() {
    if (query.matches) {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
    } else {
        document.documentElement.removeAttribute('data-bs-theme');
    }
}

setTheme();
query.addEventListener('change', setTheme);

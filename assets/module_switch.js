// The switch of a module sends its form and is disabled with a spinner meanwhile.
// Without this script the visible button [data-no-js] sends the form.
document.documentElement.classList.add('js');

// The switches that are waiting for an answer, with their label and former position.
const pending = new Map();

function restore(form) {
    const saved = pending.get(form);
    if (!saved) {
        return;
    }
    pending.delete(form);
    saved.spinner.replaceWith(saved.label);
    saved.input.checked = saved.checked;
}

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-module] input[type="checkbox"]')) {
        return;
    }
    const form = input.form;
    const label = input.closest('label');
    const checked = !input.checked;
    form.action = input.checked ? form.dataset.enable : form.dataset.disable;
    form.requestSubmit();
    const spinner = document.createElement('span');
    spinner.className = 'spinner-border spinner-border-sm';
    spinner.setAttribute('role', 'status');
    label.replaceWith(spinner);
    pending.set(form, { input, label, spinner, checked });
});

// A form that ends without an answer (network error) puts the switch back; an answer redirects and replaces the page.
document.addEventListener('turbo:submit-end', (event) => {
    const { fetchResponse, success } = event.detail;
    if (!fetchResponse || (!success && !fetchResponse.redirected)) {
        restore(event.target);
    }
});

// The page goes into the cache of Turbo with the switch as it was.
document.addEventListener('turbo:before-cache', () => {
    for (const form of [...pending.keys()]) {
        restore(form);
    }
});

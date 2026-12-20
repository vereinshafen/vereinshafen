// The switch of a module sends its form and is disabled with a spinner meanwhile.
// Without this script the visible button [data-no-js] sends the form.
document.documentElement.classList.add('js');

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-module] input[type="checkbox"]')) {
        return;
    }
    const form = input.form;
    form.action = input.checked ? form.dataset.enable : form.dataset.disable;
    form.requestSubmit();
    const spinner = document.createElement('span');
    spinner.className = 'spinner-border spinner-border-sm';
    spinner.setAttribute('role', 'status');
    spinner.dataset.moduleSpinner = '';
    input.closest('label').replaceWith(spinner);
});

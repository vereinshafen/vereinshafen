// The button that submitted a form shows the spinner while Turbo sends it.
document.addEventListener('turbo:submit-start', (event) => {
    const button = event.detail.formSubmission.submitter;
    if (!button || button.querySelector('.spinner-border')) {
        return;
    }
    const spinner = document.createElement('span');
    spinner.className = 'spinner-border spinner-border-sm me-2';
    spinner.setAttribute('role', 'status');
    spinner.setAttribute('aria-hidden', 'true');
    spinner.dataset.submitSpinner = '';
    button.prepend(spinner);
});

document.addEventListener('turbo:submit-end', (event) => {
    event.detail.formSubmission.submitter?.querySelector('[data-submit-spinner]')?.remove();
});

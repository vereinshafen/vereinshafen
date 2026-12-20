// A file over data-max-size is refused in the browser: some browsers show nothing
// when the server answers a too large request.
document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.dataset.maxSize) {
        return;
    }
    input.classList.remove('is-invalid');
    input.parentElement?.querySelectorAll('[data-max-size-error]').forEach((element) => element.remove());
    if ([...input.files].some((file) => file.size > Number(input.dataset.maxSize))) {
        input.value = '';
        input.classList.add('is-invalid');
        const message = document.createElement('div');
        message.className = 'invalid-feedback d-block';
        message.dataset.maxSizeError = '';
        message.textContent = input.dataset.maxSizeMessage ?? '';
        input.insertAdjacentElement('afterend', message);
    }
});

// A button with data-copy-from="<id>" copies the value of that field to the clipboard.
document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-copy-from]') : null;
    const field = button ? document.getElementById(button.dataset.copyFrom) : null;
    if (!button || !field || !navigator.clipboard) {
        return;
    }
    navigator.clipboard.writeText(field.value).then(() => {
        const label = button.textContent;
        button.textContent = button.dataset.copied ?? label;
        setTimeout(() => { button.textContent = label; }, 2000);
    });
});

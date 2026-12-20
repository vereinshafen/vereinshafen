import { Controller } from '@hotwired/stimulus';

/** Moves the focus where the component says after a part was added or removed, unless the user is typing elsewhere. */
export default class extends Controller {
    go(event) {
        const active = document.activeElement;
        if (active && active !== document.body && active.tagName !== 'BUTTON') {
            return;
        }
        const target = document.getElementById(event.detail.id);
        target?.focus();
        target?.select?.();
    }
}

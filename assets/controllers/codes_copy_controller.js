import { Controller } from '@hotwired/stimulus';

// Copies the recovery codes to the clipboard; where it is unavailable the text is selected to be copied by hand.
export default class extends Controller {
    static targets = ['codes', 'button'];

    copy() {
        const text = this.codesTarget.innerText;
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(() => this.confirm(), () => this.select());
        } else {
            this.select();
        }
    }

    select() {
        const range = document.createRange();
        range.selectNodeContents(this.codesTarget);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    confirm() {
        const label = this.buttonTarget.textContent;
        this.buttonTarget.textContent = this.buttonTarget.dataset.copied ?? label;
        setTimeout(() => { this.buttonTarget.textContent = label; }, 2000);
    }
}

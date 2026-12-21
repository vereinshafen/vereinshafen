import { Controller } from '@hotwired/stimulus';

// Calls the run request the page names (if one is due), reports its end and submits the form, which moves the switch on.
export default class extends Controller {
    static targets = ['form', 'ended'];
    static values = { url: String };

    connect() {
        this.timer = setTimeout(() => this.advance(), 200);
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    async advance() {
        if (this.urlValue !== '') {
            try {
                await fetch(this.urlValue, { credentials: 'same-origin' });
            } catch (error) {
                // The end is reported all the same; the server finds out what is missing.
            }
            this.endedTarget.value = '1';
        }
        this.formTarget.requestSubmit();
    }
}

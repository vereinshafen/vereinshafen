import { Controller } from '@hotwired/stimulus';

// Submits its form at once; the server answers with the page of the next step, until the run is done.
export default class extends Controller {
    static targets = ['form'];

    connect() {
        this.timer = setTimeout(() => this.formTarget.requestSubmit(), 200);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}

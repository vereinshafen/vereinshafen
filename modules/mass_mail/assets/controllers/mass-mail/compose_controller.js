import { Controller } from '@hotwired/stimulus';

/** Opens the confirmation once the component has saved the draft, and gives the focus back when it closes. */
export default class extends Controller {
    static targets = ['opener', 'trigger'];

    openDialog() {
        // A module cannot import the Modal of Tabler; clicking a hidden toggle button does the same.
        this.triggerTarget.click();
    }

    refocus() {
        this.openerTarget.focus();
    }
}

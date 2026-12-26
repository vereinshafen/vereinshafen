import { Controller } from '@hotwired/stimulus';

/** Shows the label and the help text of the identifier field that belong to the chosen account kind. */
export default class extends Controller {
    connect() {
        this.select = this.element.querySelector('select[name="kind"]');
        this.input = this.element.querySelector('[name="identifier"]');
        this.select?.addEventListener('change', () => this.show());
    }

    show() {
        const option = this.select.selectedOptions[0];
        const label = this.element.querySelector(`label[for="${this.input.id}"]`);
        const help = document.getElementById(`${this.input.id}_help`);
        if (option?.dataset.identifierLabel && label) {
            label.textContent = option.dataset.identifierLabel;
        }
        if (option?.dataset.identifierHelp && help) {
            help.textContent = option.dataset.identifierHelp;
        }
    }
}

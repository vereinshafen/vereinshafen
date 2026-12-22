import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

// The selection of a list: the "whole page" checkboxes tick all rows at once, and the button of the bar
// is enabled only with a ticked row and a chosen value. The server render is the truth; this keeps the
// boxes right between answers.
export default class extends Controller {
    static targets = ['head', 'button'];

    connect() {
        this.sync = () => this.update();
        this.element.addEventListener('change', this.sync);
        getComponent(this.element).then((component) => {
            this.component = component;
            component.on('render:finished', this.sync);
        });
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.sync);
        this.component?.off('render:finished', this.sync);
    }

    rows() {
        return [...this.element.querySelectorAll('input[name="ids[]"]')];
    }

    togglePage(event) {
        const rows = this.rows();
        const on = event.target.checked;
        rows.forEach((row) => { row.checked = on; });
        this.component?.set('selected', on ? rows.map((row) => row.value) : [], true);
        this.update();
    }

    update() {
        const rows = this.rows();
        const ticked = rows.some((row) => row.checked) || this.element.querySelector('input[name="all"]') !== null;
        const all = rows.length > 0 && rows.every((row) => row.checked);
        this.headTargets.forEach((head) => { head.checked = all; });
        if (this.hasButtonTarget) {
            const selects = [...this.element.querySelectorAll('form[data-bulk-bar] select')];
            const chosen = selects.length === 0 || selects.some((select) => select.value !== '');
            this.buttonTarget.disabled = !(ticked && chosen);
        }
    }
}

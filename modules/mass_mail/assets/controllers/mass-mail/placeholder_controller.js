import { Controller } from '@hotwired/stimulus';

/** Inserts a placeholder at the cursor of the text field. */
export default class extends Controller {
    insert({ params }) {
        const field = this.element.querySelector('textarea');
        field.setRangeText(params.text, field.selectionStart, field.selectionEnd, 'end');
        // The form model of the component listens to "change".
        field.dispatchEvent(new Event('change', { bubbles: true }));
        field.focus();
    }
}

import { Controller } from '@hotwired/stimulus';
import 'jodit';
import '../jodit/jodit.min.css';
import '../styles/mail_editor.css';

/* stimulusFetch: 'lazy' */

const { Jodit } = window;

// The editor for formatted mail text on a textarea; it loads nothing from another server.
// The placeholders value maps the text inserted ({{name}}) to its label; without any there is no menu.
export default class extends Controller {
    static values = { placeholders: Object };

    connect() {
        const textarea = this.element.querySelector('textarea');
        const placeholders = this.placeholdersValue;
        const hasPlaceholders = Object.keys(placeholders).length > 0;
        const buttons = ['bold', 'italic', '|', 'paragraph', 'ul', 'ol', '|', 'link', 'align', 'brush', '|'];
        if (hasPlaceholders) {
            buttons.push('mergeField', '|');
        }
        buttons.push('source', 'undo', 'redo');

        const options = {
            language: 'de',
            sourceEditor: 'area',
            beautifyHTML: false,
            toolbarAdaptive: false,
            statusbar: false,
            buttons,
        };
        if (hasPlaceholders) {
            options.controls = {
                mergeField: {
                    text: 'Platzhalter',
                    tooltip: 'Platzhalter einfügen',
                    list: placeholders,
                    childExec: (editor, current, { control }) => {
                        editor.s.insertNode(editor.createInside.text(control.args[0]), true, true);
                        editor.synchronizeValues();
                    },
                },
            };
        }
        this.textarea = textarea;
        this.editor = Jodit.make(textarea, options);

        // Jodit writes into the textarea late: hand the current value to every form data built from the form.
        this.form = textarea.form;
        this.onFormData = (event) => event.formData.set(textarea.name, this.current());
        this.form?.addEventListener('formdata', this.onFormData);
        // A Live Component reads the model from the textarea's change event.
        this.editor.events.on('change', () => textarea.dispatchEvent(new Event('change', { bubbles: true })));
    }

    current() {
        if (this.editor.getRealMode() === Jodit.constants.MODE_SOURCE) {
            return this.editor.container.querySelector('.jodit-source textarea').value;
        }
        return this.editor.value;
    }

    disconnect() {
        this.form?.removeEventListener('formdata', this.onFormData);
        this.editor?.destruct();
        this.editor = null;
    }
}

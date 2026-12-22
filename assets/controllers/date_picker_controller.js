import { Controller } from '@hotwired/stimulus';
import AirDatepicker from 'air-datepicker';
import localeModule from 'air-datepicker/locale/de';

const locale = localeModule.default ?? localeModule;

// A German calendar (Monday first) for a text field TT.MM.JJJJ; typing stays possible and is never rewritten.
export default class extends Controller {
    connect() {
        this.picker = new AirDatepicker(this.element, {
            locale,
            dateFormat: 'dd.MM.yyyy',
            autoClose: true,
            keyboardNav: false,
            onSelect: ({ formattedDate }) => {
                if (!formattedDate) {
                    return;
                }
                this.element.dispatchEvent(new Event('input', { bubbles: true }));
                this.element.dispatchEvent(new Event('change', { bubbles: true }));
            },
        });
        this.show = () => this.picker.show();
        this.onKey = (event) => {
            if (event.key === 'Escape') {
                this.picker.hide();
            }
        };
        this.showMonth = () => {
            const match = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(this.element.value.trim());
            if (match === null) {
                return;
            }
            const date = new Date(Number(match[3]), Number(match[2]) - 1, Number(match[1]));
            if (date.getMonth() === Number(match[2]) - 1) {
                this.picker.setViewDate(date);
            }
        };
        // Leaving the field closes the calendar; a press inside it keeps the focus in the field, so a pick is no blur.
        this.hide = () => this.picker.hide();
        this.keepFocus = (event) => event.preventDefault();
        this.picker.$datepicker.addEventListener('mousedown', this.keepFocus);
        this.element.addEventListener('blur', this.hide);
        this.element.addEventListener('click', this.show);
        this.element.addEventListener('keydown', this.onKey);
        this.element.addEventListener('input', this.showMonth);
        this.showMonth();
    }

    disconnect() {
        this.element.removeEventListener('blur', this.hide);
        this.element.removeEventListener('click', this.show);
        this.element.removeEventListener('keydown', this.onKey);
        this.element.removeEventListener('input', this.showMonth);
        this.picker.destroy();
    }
}

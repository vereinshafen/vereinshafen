import { Controller } from '@hotwired/stimulus';

// Sends the form as soon as one of its fields changes:
// <form data-controller="submit-on-change" data-action="change->submit-on-change#submit">
export default class extends Controller {
    submit() {
        this.element.requestSubmit();
    }
}

import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Sends the chosen files to the "upload" action of the compose form, one request after the other.
 * The built-in file upload of a Live Component loses files that are picked while a request runs,
 * so the files wait in a queue and join the next "upload" request.
 */
export default class extends Controller {
    static targets = ['input', 'message'];
    static values = {
        maxFile: Number,
        maxFiles: Number,
        maxTotal: Number,
        held: Number,
        heldBytes: Number,
        tooLarge: String,
        tooMany: String,
        failed: String,
    };

    waiting = [];
    component = null;

    attach = (request) => {
        if (this.waiting.length > 0 && request.actions.some((action) => action.name === 'upload')) {
            request.files['attachments[]'] = this.waiting;
            this.waiting = [];
        }
    };

    fail = () => {
        this.waiting = [];
        this.show([this.failedValue]);
    };

    async connect() {
        const component = await getComponent(this.element.closest('[data-controller~="live"]'));
        this.component = component;
        component.on('request:started', this.attach);
        component.on('response:error', this.fail);
    }

    disconnect() {
        this.component?.off('request:started', this.attach);
        this.component?.off('response:error', this.fail);
    }

    choose() {
        const input = this.inputTarget;
        const picked = [...input.files];
        input.value = '';
        // Not connected yet: the files are not taken, the message asks for another pick.
        if (this.component === null) {
            this.show([this.failedValue]);
            return;
        }
        const messages = [];
        const first = this.waiting.length === 0;
        let count = this.heldValue + this.waiting.length;
        let bytes = this.heldBytesValue + this.waiting.reduce((sum, file) => sum + file.size, 0);
        for (const file of picked) {
            if (file.size > this.maxFileValue || bytes + file.size > this.maxTotalValue) {
                messages.push(this.tooLargeValue.replace('%name%', file.name));
            } else if (count >= this.maxFilesValue) {
                messages.push(this.tooManyValue.replace('%name%', file.name));
            } else {
                this.waiting.push(file);
                count += 1;
                bytes += file.size;
            }
        }
        this.show(messages);
        if (first && this.waiting.length > 0) {
            this.component.action('upload');
        }
    }

    show(messages) {
        this.messageTarget.replaceChildren(
            ...messages.map((text) => Object.assign(document.createElement('div'), { textContent: text })),
        );
    }
}

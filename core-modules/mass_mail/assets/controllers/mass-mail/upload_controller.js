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
        lost: String,
    };

    waiting = [];
    component = null;
    carried = false;
    lost = false;

    attach = (request) => {
        this.carried = false;
        if (this.waiting.length > 0 && request.actions.some((action) => action.name === 'upload')) {
            request.files['attachments[]'] = this.waiting;
            this.waiting = [];
            this.carried = true;
            // In a batch with "confirm" the 422 of an invalid form would stop "upload" from running.
            request.actions.sort((a, b) => (b.name === 'upload') - (a.name === 'upload'));
        }
    };

    // A request that got an answer, but not a rendered component.
    fail = () => {
        if (this.carried || this.waiting.length > 0) {
            this.waiting = [];
            this.show([this.failedValue]);
        }
        this.carried = false;
    };

    // A request that got no answer at all (connection lost): the component stays busy, so the page must be loaded again.
    watch = (element, request) => {
        request.promise.catch(() => {
            this.lost = true;
            this.waiting = [];
            this.show([this.lostValue]);
        });
    };

    async connect() {
        const component = await getComponent(this.element.closest('[data-controller~="live"]'));
        this.component = component;
        component.on('request:started', this.attach);
        component.on('response:error', this.fail);
        component.on('loading.state:started', this.watch);
    }

    disconnect() {
        this.component?.off('request:started', this.attach);
        this.component?.off('response:error', this.fail);
        this.component?.off('loading.state:started', this.watch);
    }

    choose() {
        const input = this.inputTarget;
        const picked = [...input.files];
        input.value = '';
        // Not connected yet: the files are not taken, the message asks for another pick. After a lost request nothing is taken either.
        if (this.component === null || this.lost) {
            this.show([this.lost ? this.lostValue : this.failedValue]);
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

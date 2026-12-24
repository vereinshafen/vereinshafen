import { Controller } from '@hotwired/stimulus';

// Creates or uses a security key or passkey through the browser's WebAuthn dialog. The server's options come as JSON
// (`options`), the browser's answer goes as JSON into the hidden field `response` and the form is sent. The elements of
// the target `offer` stay hidden where the browser lacks the JSON functions or the page is not a secure context.
export default class extends Controller {
    static values = { mode: String, options: String, auto: Boolean };
    static targets = ['offer', 'response', 'error', 'unsupported'];

    connect() {
        if (!this.supported()) {
            return;
        }
        this.unsupportedTargets.forEach((element) => element.classList.add('d-none'));
        this.offerTargets.forEach((element) => element.classList.remove('d-none'));
        if (this.autoValue && this.modeValue === 'get') {
            this.run();
        }
    }

    supported() {
        const credential = window.PublicKeyCredential;
        if (!window.isSecureContext || !credential || !credential.prototype || typeof credential.prototype.toJSON !== 'function' || !navigator.credentials) {
            return false;
        }
        const parse = this.modeValue === 'create' ? 'parseCreationOptionsFromJSON' : 'parseRequestOptionsFromJSON';

        return typeof credential[parse] === 'function';
    }

    async run(event) {
        if (event) {
            event.preventDefault();
        }
        if (this.running) {
            return;
        }
        this.running = true;
        this.hideError();
        try {
            const options = JSON.parse(this.optionsValue);
            let credential;
            if (this.modeValue === 'create') {
                credential = await navigator.credentials.create({ publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(options) });
            } else {
                credential = await navigator.credentials.get({ publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options) });
            }
            if (!credential) {
                throw new Error('empty');
            }
            this.responseTarget.value = JSON.stringify(credential.toJSON());
            const form = this.element instanceof HTMLFormElement ? this.element : this.element.closest('form');
            form.requestSubmit();
        } catch (error) {
            this.showError();
        } finally {
            this.running = false;
        }
    }

    showError() {
        if (this.hasErrorTarget) {
            this.errorTarget.classList.remove('d-none');
        }
    }

    hideError() {
        if (this.hasErrorTarget) {
            this.errorTarget.classList.add('d-none');
        }
    }
}

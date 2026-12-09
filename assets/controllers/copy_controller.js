import { Controller } from '@hotwired/stimulus';

/* Kopiowanie tekstu (np. nowego klucza API) do schowka. */
export default class extends Controller {
    static values = { text: String, done: String };
    static targets = ['button'];

    async copy() {
        try {
            await navigator.clipboard.writeText(this.textValue);
        } catch {
            return;
        }
        const original = this.buttonTarget.textContent;
        this.buttonTarget.textContent = this.doneValue;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            this.buttonTarget.textContent = original;
        }, 2000);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}

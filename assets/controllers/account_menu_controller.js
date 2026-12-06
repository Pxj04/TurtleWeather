import { Controller } from '@hotwired/stimulus';

/*
 * Rozwijane menu konta w nagłówku (jak na GitHubie).
 * Otwiera się kliknięciem w „Konto”, zamyka kliknięciem obok, klawiszem Esc albo po wyborze pozycji.
 */
export default class extends Controller {
    static targets = ['button', 'panel'];

    toggle() {
        this.panelTarget.hidden ? this.open() : this.close();
    }

    open() {
        this.panelTarget.hidden = false;
        this.buttonTarget.setAttribute('aria-expanded', 'true');
        this.panelTarget.querySelector('a')?.focus();
    }

    close() {
        if (this.panelTarget.hidden) return;
        this.panelTarget.hidden = true;
        this.buttonTarget.setAttribute('aria-expanded', 'false');
    }

    outside(event) {
        if (!this.element.contains(event.target)) this.close();
    }
}

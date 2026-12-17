import { Controller } from '@hotwired/stimulus';

/** Mobile menu: opens and closes the sidebar. */
export default class extends Controller {
    static targets = ['panel', 'veil', 'toggle'];

    toggle() {
        this.setOpen(!this.panelTarget.classList.contains('is-open'));
    }

    close() {
        this.setOpen(false);
    }

    setOpen(open) {
        this.panelTarget.classList.toggle('is-open', open);
        this.veilTarget.hidden = !open;
        this.toggleTarget.setAttribute('aria-expanded', String(open));
        if (open) this.panelTarget.querySelector('a')?.focus();
    }
}

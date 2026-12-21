import { Controller } from '@hotwired/stimulus';

/** Applies the filters while the user types or picks a value. */
export default class extends Controller {
    static targets = ['button'];

    connect() {
        this.buttonTargets.forEach((button) => { button.hidden = true; }); // useless with JavaScript
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    submitSoon() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.element.requestSubmit(), 300);
    }

    submitNow() {
        clearTimeout(this.timer);
        this.element.requestSubmit();
    }
}

import { Controller } from '@hotwired/stimulus';

/** One toast: removes itself after a few seconds, pauses while hovered. */
export default class extends Controller {
    connect() {
        this.element.addEventListener('mouseenter', this.pause);
        this.element.addEventListener('mouseleave', this.start);
        this.start();
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    start = () => { this.timer = setTimeout(() => this.close(), 6000); };
    pause = () => clearTimeout(this.timer);

    close() {
        this.element.classList.add('is-leaving');
        setTimeout(() => this.element.remove(), 250);
    }
}

import { Controller } from '@hotwired/stimulus';

/** Reply box of the chat: grows with the text, sends with Ctrl+Enter, turns yellow for an internal note. */
export default class extends Controller {
    static targets = ['internal'];

    grow({ target }) {
        target.style.height = 'auto';
        target.style.height = `${Math.min(target.scrollHeight + 2, 240)}px`;
    }

    send() {
        this.element.requestSubmit();
    }

    mark() {
        this.element.classList.toggle('is-internal', this.internalTarget.checked);
    }
}

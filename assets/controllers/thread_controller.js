import { Controller } from '@hotwired/stimulus';

/** Chat: opens on the latest message. */
export default class extends Controller {
    connect() {
        this.element.scrollTop = this.element.scrollHeight;
    }
}

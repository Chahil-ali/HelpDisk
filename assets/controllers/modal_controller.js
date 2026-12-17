import { Controller } from '@hotwired/stimulus';

/**
 * The single <dialog> of the app. Its content is a Turbo Frame with the id "modal":
 * every link with data-turbo-frame="modal" opens inside it.
 */
export default class extends Controller {
    static targets = ['frame'];

    connect() {
        // Another controller (metro board, 3D building) can open a page in the modal
        this.onOpen = (event) => this.load(event.detail.url);
        window.addEventListener('modal:open', this.onOpen);
        this.onClose = () => this.close();
        window.addEventListener('modal:close', this.onClose);
    }

    disconnect() {
        window.removeEventListener('modal:open', this.onOpen);
        window.removeEventListener('modal:close', this.onClose);
        if (this.element.open) this.element.close();
    }

    load(url) {
        this.frameTarget.innerHTML = '<p class="modal-loading">Chargement…</p>';
        this.frameTarget.src = url;
        this.show();
    }

    show() {
        if (!this.element.open) this.element.showModal();
    }

    close() {
        if (this.element.open) this.element.close();
    }

    // Native "close" event (Escape key, close button, or close())
    closed() {
        this.frameTarget.removeAttribute('src');
        this.frameTarget.innerHTML = '';
        window.dispatchEvent(new CustomEvent('modal:closed'));
    }

    // A click on the backdrop hits the <dialog> itself, not its content
    backdrop(event) {
        if (event.target === this.element) this.close();
    }
}

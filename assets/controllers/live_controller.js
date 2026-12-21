import { Controller } from '@hotwired/stimulus';

/**
 * Keeps a part of the page up to date.
 * Placed on a Turbo Frame with a src: reloads it every 30 seconds, and at once when
 * a "tickets:changed" event says that something moved.
 */
export default class extends Controller {
    static values = { interval: { type: Number, default: 30000 } };

    connect() {
        // The page already contains the content: mark the frame as loaded before enabling it
        if (this.element.disabled) {
            this.element.setAttribute('complete', '');
            this.element.disabled = false;
        }
        this.timer = setInterval(() => this.refresh(), this.intervalValue);
        window.addEventListener('tickets:changed', this.refresh);
    }

    disconnect() {
        clearInterval(this.timer);
        window.removeEventListener('tickets:changed', this.refresh);
    }

    refresh = async () => {
        // Never redraw under the user's hand, nor in a hidden tab
        if (document.hidden || document.body.classList.contains('is-busy')) return;
        // One request at a time: a change that arrives meanwhile is loaded just after
        if (this.loading) {
            this.again = true;
            return;
        }
        this.loading = true;
        try {
            await this.element.reload();
        } finally {
            this.loading = false;
        }
        if (this.again) {
            this.again = false;
            this.refresh();
        }
    };
}

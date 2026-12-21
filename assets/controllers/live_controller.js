import { Controller } from '@hotwired/stimulus';

/**
 * Keeps a part of the page up to date: placed on a Turbo Frame with a src, it reloads the frame
 * at each "tickets:changed" event (sent by live_source_controller.js and after the user's own actions).
 */
export default class extends Controller {
    connect() {
        // The page already contains the content: mark the frame as loaded before enabling it
        if (this.element.disabled) {
            this.element.setAttribute('complete', '');
            this.element.disabled = false;
        }
        window.addEventListener('tickets:changed', this.refresh);
    }

    disconnect() {
        window.removeEventListener('tickets:changed', this.refresh);
    }

    refresh = async () => {
        // A lazy frame that was never shown has nothing to refresh
        if (this.element.loading === 'lazy' && !this.element.complete) return;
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
        } catch {
            // Network problem: the old content stays, the next refresh will try again
        } finally {
            this.loading = false;
        }
        if (this.again) {
            this.again = false;
            this.refresh();
        }
    };
}

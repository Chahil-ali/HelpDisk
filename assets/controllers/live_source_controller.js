import { Controller } from '@hotwired/stimulus';

/**
 * Tells the page that the tickets may have changed, with a "tickets:changed" event.
 * Placed once in the layout. The metro board, the dashboard and the building listen to it.
 */
export default class extends Controller {
    static values = { interval: { type: Number, default: 30000 } };

    connect() {
        this.timer = setInterval(() => window.dispatchEvent(new CustomEvent('tickets:changed')), this.intervalValue);
    }

    disconnect() {
        clearInterval(this.timer);
    }
}

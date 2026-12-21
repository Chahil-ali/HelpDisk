import { Controller } from '@hotwired/stimulus';

/**
 * Tells the page that the tickets may have changed, with a "tickets:changed" event.
 * Placed once in the layout. The metro board, the dashboard and the building listen to it.
 *
 * Without a Mercure hub: every 30 seconds.
 * With a hub: at once, plus every 2 minutes because the deadlines also move with time.
 */
export default class extends Controller {
    static values = {
        interval: { type: Number, default: 30000 },
        slowInterval: { type: Number, default: 120000 },
        hub: String,
    };

    connect() {
        this.every(this.intervalValue);
        if (this.hubValue) this.listen();
    }

    disconnect() {
        clearInterval(this.timer);
        clearTimeout(this.soon);
        this.source?.close();
        this.delay = null;
    }

    listen() {
        const url = new URL(this.hubValue);
        url.searchParams.append('topic', 'helpdesk/tickets');
        this.source = new EventSource(url);
        this.source.onopen = () => this.every(this.slowIntervalValue);
        // Hub stopped: back to 30 seconds. The browser tries to reconnect by itself
        this.source.onerror = () => this.every(this.intervalValue);
        this.source.onmessage = () => {
            // Several changes in a row = one refresh
            clearTimeout(this.soon);
            this.soon = setTimeout(this.announce, 250);
        };
    }

    every(delay) {
        if (delay === this.delay) return;
        this.delay = delay;
        clearInterval(this.timer);
        this.timer = setInterval(this.announce, delay);
    }

    announce = () => window.dispatchEvent(new CustomEvent('tickets:changed'));
}

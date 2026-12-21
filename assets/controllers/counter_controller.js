import { Controller } from '@hotwired/stimulus';
import { formatDuration } from '../lib/format.js';
import { reducedMotion } from '../lib/motion.js';

/** Number that counts up to its value, then from the old to the new value at each refresh. */
export default class extends Controller {
    static values = { number: Number, format: String };

    numberValueChanged(number) {
        cancelAnimationFrame(this.frame);
        if (number < 0) return; // no data yet: the server has written "–"
        const from = this.shown ?? 0;
        if (reducedMotion() || from === number) {
            this.show(number);
            return;
        }
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / 900);
            this.show(from + (number - from) * (1 - (1 - t) ** 3));
            if (t < 1) this.frame = requestAnimationFrame(step);
        };
        this.frame = requestAnimationFrame(step);
    }

    show(number) {
        this.shown = number;
        const rounded = Math.round(number);
        this.element.textContent = this.formatValue === 'duration' ? formatDuration(rounded) : rounded;
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
    }
}

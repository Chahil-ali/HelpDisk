import { Controller } from '@hotwired/stimulus';
import { formatDuration } from '../lib/format.js';

/** Keeps an SLA countdown up to date. Same wording as sla_text() in HelpDeskExtension.php. */
export default class extends Controller {
    static values = { due: Number, lateClass: String };

    connect() {
        this.tick();
        this.timer = setInterval(() => this.tick(), 20000);
    }

    disconnect() {
        clearInterval(this.timer);
    }

    tick() {
        const minutes = Math.trunc((this.dueValue - Date.now() / 1000) / 60);
        const late = this.dueValue * 1000 < Date.now();
        this.element.textContent = late ? `Retard de ${formatDuration(-minutes)}` : `Reste ${formatDuration(minutes)}`;
        if (this.lateClassValue) this.element.classList.toggle(this.lateClassValue, late);
    }
}

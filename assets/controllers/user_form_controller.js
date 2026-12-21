import { Controller } from '@hotwired/stimulus';

/** User form: live avatar, and technician fields shown only for technicians. */
export default class extends Controller {
    static targets = ['first', 'last', 'color', 'avatar', 'role', 'technician'];

    connect() {
        this.toggle();
    }

    toggle() {
        this.technicianTarget.hidden = this.roleTarget.value !== 'ROLE_TECH';
    }

    preview() {
        this.avatarTarget.style.setProperty('--avatar', this.colorTarget.value);
        this.avatarTarget.textContent = (this.firstTarget.value.slice(0, 1) + this.lastTarget.value.slice(0, 1)).toUpperCase();
    }
}

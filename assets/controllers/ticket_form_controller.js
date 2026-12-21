import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';
import { reducedMotion, wait } from '../lib/motion.js';

/**
 * New / edit ticket form:
 * - fills the boarding-pass preview while typing (priority, color, deadline);
 * - after a successful creation, "prints" the real pass, then opens the ticket page.
 * The priority matrix comes from PHP (PriorityCalculator): the rule is written only once.
 */
export default class extends Controller {
    static targets = ['pass', 'priority', 'titlePreview', 'code', 'place', 'categoryPreview', 'deadline', 'sla', 'desk', 'rule', 'cell', 'printer', 'paper', 'printerText'];
    static values = { matrix: Object, priorities: Object, created: Number, print: Boolean };

    connect() {
        this.form = this.element.querySelector('form');
        this.refresh();
    }

    refresh() {
        const impact = Number(this.checked('impact')?.value ?? 1);
        const urgency = Number(this.checked('urgency')?.value ?? 1);
        const value = this.matrixValue[impact][urgency];
        const priority = this.prioritiesValue[value];

        this.passTarget.className = this.passTarget.className.replace(/prio-\d/, `prio-${value}`);
        this.priorityTarget.textContent = priority.label.toLowerCase();
        this.slaTarget.textContent = priority.sla;
        this.cellTargets.forEach((cell) => cell.classList.toggle('is-current', cell.dataset.key === `${impact}-${urgency}`));
        this.ruleTarget.textContent = `Priorité ${priority.label.toLowerCase()} : à résoudre en ${priority.sla}.`;

        const start = this.createdValue ? this.createdValue * 1000 : Date.now();
        this.deadlineTarget.textContent = new Date(start + priority.hours * 3600000)
            .toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

        this.titlePreviewTarget.textContent = this.field('title').value || 'Votre titre apparaît ici';
        this.categoryPreviewTarget.textContent = this.checked('category')?.dataset.label ?? '–';

        const department = this.field('department').selectedOptions[0];
        const desk = this.field('deskNumber');
        if (department?.dataset.desks) desk.max = department.dataset.desks;
        this.deskTarget.textContent = desk.value || '–';
        this.codeTarget.textContent = department?.value ? department.text.slice(0, 3).toUpperCase() : '···';
        this.placeTarget.textContent = department?.value ? `${department.text}, bureau ${desk.value || '–'}` : 'Service, bureau';
    }

    field(name) {
        return this.form.elements[`ticket[${name}]`];
    }

    checked(name) {
        return this.form.querySelector(`input[name="ticket[${name}]"]:checked`);
    }

    // --- Printing animation ---

    submitStart() {
        this.response = null;
    }

    /** Turbo received the ticket page after the redirect: keep its HTML to print the real pass. */
    keepResponse(event) {
        const { fetchResponse } = event.detail;
        if (fetchResponse.succeeded && fetchResponse.redirected) this.response = fetchResponse.responseHTML;
    }

    async printBeforeVisit(event) {
        if (!this.printValue || !this.response || reducedMotion()) return;

        const url = event.detail.url;
        event.preventDefault();
        const html = await this.response;
        this.response = null;

        const pass = new DOMParser().parseFromString(html, 'text/html').querySelector('.pass');
        if (pass) {
            this.paperTarget.replaceChildren(document.adoptNode(pass));
            this.printerTextTarget.textContent = `Ticket ${pass.querySelector('.pass-reference').textContent} créé`;
            this.printerTarget.hidden = false;
            await wait(2300);
        }
        visit(url);
    }
}

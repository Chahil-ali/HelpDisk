import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';
import { post } from '../lib/api.js';
import { toast } from '../lib/toast.js';
import { playAssignments } from '../lib/auto_assign_animation.js';

/**
 * "Assigner automatiquement" buttons (one ticket or all).
 * PHP chooses the technician (AutoAssigner). This controller only plays the result.
 */
export default class extends Controller {
    static values = { reload: Boolean };

    async run(event) {
        event.preventDefault();
        if (document.body.classList.contains('is-busy')) return;
        document.body.classList.add('is-busy');
        const button = this.element.querySelector('button');
        button.disabled = true;

        try {
            const answer = await post(this.element.action, new FormData(this.element));
            if (!answer.ok) {
                toast(answer.message, 'error');
                return;
            }
            if (!answer.assignments.length) toast(answer.message, 'info');
            await playAssignments(answer.assignments);
        } finally {
            button.disabled = false;
            document.body.classList.remove('is-busy');
        }

        if (this.reloadValue) visit(window.location.href, { action: 'replace' });
        else window.dispatchEvent(new CustomEvent('tickets:changed'));
    }
}

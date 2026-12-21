import { Controller } from '@hotwired/stimulus';
import Sortable from 'sortablejs';
import { post } from '../lib/api.js';
import { toast } from '../lib/toast.js';

/**
 * Metro board: drag-and-drop of the carriages with SortableJS.
 * A drop calls a Symfony route. The server decides: if it refuses, the carriage goes back.
 */
export default class extends Controller {
    static targets = ['platform', 'board'];
    static values = { transitions: Object, labels: Object, token: String, admin: Boolean, me: Number };

    // Called for each platform, also when the board is refreshed
    platformTargetConnected(platform) {
        platform.sortable = Sortable.create(platform, {
            group: 'metro',
            draggable: '.carriage',
            sort: false, // the order is fixed by priority and deadline
            animation: 180,
            forceFallback: true, // same look and same behavior in every browser
            fallbackOnBody: true,
            fallbackTolerance: 4,
            fallbackClass: 'is-flying',
            ghostClass: 'is-ghost',
            delay: 160,
            delayOnTouchOnly: true, // a finger can still scroll the page
            filter: 'button, summary, details',
            preventOnFilter: false,
            onStart: (event) => this.start(event),
            onEnd: (event) => this.drop(event),
        });
    }

    platformTargetDisconnected(platform) {
        platform.sortable?.destroy();
    }

    /** Highlights the platforms where this carriage can really go. */
    start({ from }) {
        document.body.classList.add('is-busy');
        const reachable = this.transitionsValue[from.dataset.status] ?? {};
        this.platformTargets.forEach((platform) => {
            const sameLine = platform.dataset.technician === from.dataset.technician;
            const possible = platform === from || (sameLine ? platform.dataset.status in reachable : this.canAssign(from, platform));
            platform.classList.toggle('is-open', possible);
        });
    }

    async drop({ item, from, to, oldIndex }) {
        this.platformTargets.forEach((platform) => platform.classList.remove('is-open'));
        if (from === to) {
            this.finish();
            return;
        }

        const putBack = () => from.insertBefore(item, from.children[oldIndex] ?? null);
        const action = this.actionFor(item, from, to);
        if (action.refused) {
            putBack();
            this.refuse(item, action.refused);
            return;
        }

        const answer = await post(action.url, { _token: this.tokenValue, ...action.data });
        if (answer.ok) {
            toast(answer.message, 'success');
            this.finish(true);
        } else if (answer.commentRequired) {
            putBack();
            this.askComment(answer.formUrl);
        } else {
            putBack();
            this.refuse(item, answer.message);
        }
    }

    /** Which route matches this move? */
    actionFor(item, from, to) {
        // Another technician's line: it is an assignment
        if (from.dataset.technician !== to.dataset.technician) {
            if (!to.dataset.technician) return { refused: 'Un ticket assigné garde toujours un technicien. Déposez-le sur une autre ligne.' };
            if (this.adminValue) return { url: item.dataset.assignUrl, data: { technician: to.dataset.technician } };
            if (!from.dataset.technician) return { url: item.dataset.takeUrl, data: {} };
            return { refused: 'Seul le responsable peut changer le technicien d\'un ticket.' };
        }

        const name = this.transitionsValue[from.dataset.status]?.[to.dataset.status];
        if (!name) {
            const [start, end] = [this.labelsValue[from.dataset.status], this.labelsValue[to.dataset.status]];
            return { refused: `Pas de ligne directe entre « ${start} » et « ${end} ».` };
        }
        return { url: item.dataset.transitionUrl.replace('__name__', name), data: {} };
    }

    canAssign(from, to) {
        return Boolean(to.dataset.technician) && (this.adminValue || (!from.dataset.technician && Number(to.dataset.technician) === this.meValue));
    }

    refuse(item, message) {
        item.classList.add('is-refused');
        setTimeout(() => item.classList.remove('is-refused'), 500);
        toast(message, 'error');
        this.finish();
    }

    askComment(url) {
        this.finish();
        window.dispatchEvent(new CustomEvent('modal:open', { detail: { url } }));
    }

    /** Buttons of the carriage menu and comment form of the modal: same routes, sent without leaving the board. */
    async submitForm(event) {
        const form = event.target;
        if (!form.matches('[data-board-form], [data-transition-form]')) return;
        event.preventDefault();

        const answer = await post(form.action, new FormData(form));
        if (answer.commentRequired) {
            this.askComment(answer.formUrl);
        } else if (answer.ok) {
            window.dispatchEvent(new CustomEvent('modal:close'));
            toast(answer.message, 'success');
            this.finish(true);
        } else {
            toast(answer.message, 'error');
        }
    }

    finish(changed = false) {
        document.body.classList.remove('is-busy');
        if (changed) window.dispatchEvent(new CustomEvent('tickets:changed'));
    }

    disconnect() {
        document.body.classList.remove('is-busy');
    }
}

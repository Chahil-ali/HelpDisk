/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';
import { reducedMotion } from '../lib/motion.js';

const STORAGE_KEY = 'building-mode';

/**
 * Building page and dashboard panel: chooses between the 3D scene and the 2D plan,
 * loads the data and connects the scene to the page (floor buttons, tooltip, ticket window).
 */
export default class extends Controller {
    static targets = ['bar', 'mode', 'message', 'back', 'stage', 'floors', 'tip', 'loading', 'plan'];
    static values = { url: String, zoom: Boolean };

    connect() {
        this.barTarget.hidden = false;
        window.addEventListener('tickets:changed', this.refresh);

        const saved = localStorage.getItem(STORAGE_KEY);
        if (!hasWebGL()) {
            this.modeTargets.find((button) => button.dataset.buildingModeParam === '3d').disabled = true;
            this.show('2d', 'Votre navigateur ne peut pas afficher la 3D.');
        } else if (saved) {
            this.show(saved);
        } else if (reducedMotion()) {
            this.show('2d', 'Plan 2D affiché : les animations sont réduites sur votre appareil.');
        } else {
            this.show('3d');
        }
    }

    disconnect() {
        window.removeEventListener('tickets:changed', this.refresh);
        this.stop();
    }

    choose({ params: { mode } }) {
        localStorage.setItem(STORAGE_KEY, mode);
        this.show(mode);
    }

    show(mode, message = '') {
        this.messageTarget.textContent = message;
        this.modeTargets.forEach((button) => button.setAttribute('aria-pressed', button.dataset.buildingModeParam === mode));
        this.stageTarget.hidden = mode !== '3d';
        this.planTarget.hidden = mode === '3d';
        if (mode === '3d') this.start();
        else this.stop();
    }

    async start() {
        if (this.scene || this.starting) return;
        this.starting = true;
        this.loadingTarget.hidden = false;
        try {
            // three.js is a big file: it is only downloaded here
            const [{ BuildingScene }, data] = await Promise.all([import('../lib/building/scene.js'), this.load(), document.fonts.ready]);
            if (!this.element.isConnected || this.stageTarget.hidden) return;
            this.scene = new BuildingScene(this.stageTarget, {
                zoom: this.zoomValue,
                onHover: (hit) => this.hover(hit),
                onTicket: (ticket) => this.openCard(ticket.cardUrl),
                onFocus: (id) => this.focused(id),
            });
            this.draw(data);
        } catch (error) {
            console.error(error);
            this.show('2d', 'La vue 3D n\'a pas pu démarrer. Voici le plan 2D.');
        } finally {
            this.starting = false;
            this.loadingTarget.hidden = true;
        }
    }

    stop() {
        this.scene?.dispose();
        this.scene = null;
        this.backTarget.hidden = true;
    }

    async load() {
        const response = await fetch(this.urlValue, { headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) throw new Error(`Building data: HTTP ${response.status}`);
        return response.json();
    }

    refresh = async () => {
        if (!this.scene || document.hidden) return;
        try {
            const data = await this.load();
            if (this.scene) this.draw(data);
        } catch {
            // Network problem: the scene keeps its last data, the next refresh will try again
        }
    };

    draw(data) {
        this.scene.setData(data);
        // The floors as buttons, from the top: usable with the keyboard
        const buttons = [...data.departments].reverse().map(({ id, name, open }) => {
            const count = Object.assign(document.createElement('span'), { textContent: open });
            count.setAttribute('aria-label', openTickets(open));
            const button = Object.assign(document.createElement('button'), { type: 'button' });
            button.dataset.action = 'building#floor';
            button.dataset.buildingIdParam = id;
            button.append(name, ' ', count);
            return button;
        });
        // Nothing is replaced when nothing changed: the keyboard focus stays where it is
        const html = buttons.map((button) => button.outerHTML).join('');
        if (html !== this.floorsHtml) this.floorsTarget.replaceChildren(...buttons);
        this.floorsHtml = html;
        this.focused(this.scene.focused);
    }

    /** Click on a ticket of the 2D plan (Turbo does not follow the links of an SVG). */
    ticket(event) {
        this.openCard(event.currentTarget.getAttribute('href'));
    }

    openCard(url) {
        window.dispatchEvent(new CustomEvent('modal:open', { detail: { url } }));
    }

    floor({ params: { id } }) {
        this.scene?.focus(this.scene.focused === id ? null : id);
    }

    overview() {
        this.scene?.focus(null);
    }

    focused(id) {
        this.backTarget.hidden = id === null;
        for (const button of this.floorsTarget.children) {
            button.setAttribute('aria-pressed', Number(button.dataset.buildingIdParam) === id);
        }
    }

    hover(hit) {
        this.tipTarget.hidden = !hit;
        if (!hit) return;
        const { ticket, floor } = hit;
        this.tipTarget.textContent = ticket
            ? `${ticket.reference} : ${ticket.title} (${ticket.priorityLabel.toLowerCase()}${ticket.late ? ', en retard' : ''})`
            : `${floor.name} — ${openTickets(floor.open)}`;
        const box = this.stageTarget.getBoundingClientRect();
        const x = Math.min(Math.max(hit.x - box.left, 140), box.width - 140);
        this.tipTarget.style.translate = `calc(${x}px - 50%) calc(${hit.y - box.top}px - 100% - 16px)`;
    }
}

function openTickets(count) {
    if (!count) return 'aucun ticket ouvert';
    return count > 1 ? `${count} tickets ouverts` : '1 ticket ouvert';
}

function hasWebGL() {
    try {
        const context = document.createElement('canvas').getContext('webgl2');
        context?.getExtension('WEBGL_lose_context')?.loseContext();
        return Boolean(context);
    } catch {
        return false;
    }
}

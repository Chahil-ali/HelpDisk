import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';
import { reducedMotion } from '../lib/motion.js';
import { formatDuration } from '../lib/format.js';

// Same colours as --prio-basse … --prio-urgente in tokens.css: a canvas cannot read CSS variables
const COLORS = { 1: '#3e9b6a', 2: '#c9a20b', 3: '#dd6b20', 4: '#d23c3c' };
const TURN = 5200; // one rotation of the beam, in ms
const DAY = 1440;
const RINGS = [60, DAY, 3 * DAY, 7 * DAY, 14 * DAY]; // minutes
const RING_LABELS = ['1 h', '1 j', '3 j', '7 j', '14 j'];

/**
 * Radar drawn on a canvas. Each blip is an open ticket:
 * distance from the center = age, size = priority, color = priority, ring = overdue.
 * A blip lights up when the beam passes over it.
 */
export default class extends Controller {
    static targets = ['canvas', 'tip'];
    static values = { tickets: Array };

    connect() {
        this.ctx = this.canvasTarget.getContext('2d');
        this.still = reducedMotion();
        this.resizer = new ResizeObserver(() => this.resize());
        this.resizer.observe(this.element);
        // Nothing is drawn while the radar is out of the screen
        this.watcher = new IntersectionObserver(([entry]) => {
            this.visible = entry.isIntersecting;
            this.loop();
        });
        this.watcher.observe(this.element);
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
        this.frame = null;
        this.visible = false;
        this.resizer.disconnect();
        this.watcher.disconnect();
    }

    // New data after a refresh: the beam does not stop
    ticketsValueChanged() {
        if (this.size) this.place();
        if (this.still && this.ctx) this.draw(0);
    }

    resize() {
        const box = this.element.getBoundingClientRect();
        const size = Math.min(box.width, box.height);
        if (!size) return;
        const ratio = Math.min(window.devicePixelRatio, 2);
        this.size = size;
        this.canvasTarget.width = this.canvasTarget.height = size * ratio;
        this.canvasTarget.style.width = this.canvasTarget.style.height = `${size}px`;
        this.ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        this.radius = size / 2 - 14;
        this.place();
        this.draw(performance.now());
    }

    /** Age (minutes) => distance. The rings are evenly spaced, so recent tickets have room too. */
    distance(age) {
        const step = 1 / RINGS.length;
        for (let i = 0; i < RINGS.length; i++) {
            if (age <= RINGS[i]) {
                const start = i ? RINGS[i - 1] : 0;
                return (i + (age - start) / (RINGS[i] - start)) * step;
            }
        }
        return 1;
    }

    place() {
        const now = Date.now() / 1000;
        this.blips = this.ticketsValue.map((ticket) => {
            // The golden angle spreads the blips; it only depends on the id, so a ticket keeps its direction
            const angle = (ticket.id * 2.39996) % (2 * Math.PI);
            const distance = (0.08 + 0.92 * this.distance((now - ticket.created) / 60)) * this.radius;
            return {
                ...ticket,
                angle,
                x: this.size / 2 + Math.cos(angle) * distance,
                y: this.size / 2 + Math.sin(angle) * distance,
                r: 2.5 + ticket.priority * 1.4,
            };
        });
    }

    loop = () => {
        cancelAnimationFrame(this.frame);
        if (!this.visible || !this.size) return;
        this.draw(performance.now());
        if (!this.still) this.frame = requestAnimationFrame(this.loop);
    };

    draw(now) {
        const { ctx, size, radius } = this;
        if (!size) return;
        const c = size / 2;
        ctx.clearRect(0, 0, size, size);

        // Rings and cross
        ctx.strokeStyle = '#dde3e9';
        ctx.lineWidth = 1;
        RINGS.forEach((_, i) => {
            ctx.beginPath();
            ctx.arc(c, c, (0.08 + (0.92 * (i + 1)) / RINGS.length) * radius, 0, 2 * Math.PI);
            ctx.stroke();
        });
        ctx.beginPath();
        ctx.moveTo(c - radius, c); ctx.lineTo(c + radius, c);
        ctx.moveTo(c, c - radius); ctx.lineTo(c, c + radius);
        ctx.stroke();

        // Beam with its trail
        const beam = this.still ? 0 : ((now % TURN) / TURN) * 2 * Math.PI;
        if (!this.still) {
            const trail = ctx.createConicGradient(beam - 1.1, c, c);
            trail.addColorStop(0, 'rgb(14 92 102 / 0)');
            trail.addColorStop(1.1 / (2 * Math.PI), 'rgb(14 92 102 / .2)');
            trail.addColorStop(1.1 / (2 * Math.PI) + 0.001, 'rgb(14 92 102 / 0)');
            ctx.fillStyle = trail;
            ctx.beginPath();
            ctx.arc(c, c, radius, 0, 2 * Math.PI);
            ctx.fill();
        }

        // Ring labels
        ctx.font = '500 11px "Instrument Sans Variable", system-ui';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        RING_LABELS.forEach((label, i) => {
            const y = c - (0.08 + (0.92 * (i + 1)) / RINGS.length) * radius;
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(c - 15, y - 7, 30, 14);
            ctx.fillStyle = '#5b6875';
            ctx.fillText(label, c, y);
        });

        for (const blip of this.blips) {
            // 1 just after the beam, then fades until the next turn
            const since = this.still ? 0 : ((beam - blip.angle + 4 * Math.PI) % (2 * Math.PI)) / (2 * Math.PI);
            const light = this.still ? 1 : 0.45 + 0.55 * (1 - since) ** 2;
            const hovered = blip === this.hovered;
            const pulse = blip.priority === 4 && !this.still ? 1 + 0.18 * Math.sin(now / 220) : 1;

            ctx.globalAlpha = hovered ? 1 : light;
            ctx.fillStyle = COLORS[blip.priority];
            ctx.beginPath();
            ctx.arc(blip.x, blip.y, blip.r * pulse * (hovered ? 1.35 : 1), 0, 2 * Math.PI);
            ctx.fill();
            if (blip.late || hovered) {
                ctx.strokeStyle = hovered ? '#15212b' : '#c93535';
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.arc(blip.x, blip.y, blip.r * pulse + 4.5, 0, 2 * Math.PI);
                ctx.stroke();
            }
        }
        ctx.globalAlpha = 1;
    }

    hover(event) {
        const box = this.canvasTarget.getBoundingClientRect();
        const x = event.clientX - box.left;
        const y = event.clientY - box.top;
        // The target is bigger than the dot: 16 px around it
        let best = 16;
        let found = null;
        for (const blip of this.blips ?? []) {
            const d = Math.hypot(blip.x - x, blip.y - y);
            if (d < best) [best, found] = [d, blip];
        }
        this.hovered = found;
        this.canvasTarget.style.cursor = found ? 'pointer' : 'default';
        this.tipTarget.hidden = !found;
        if (found) {
            const age = formatDuration((Date.now() / 1000 - found.created) / 60);
            this.tipTarget.replaceChildren(
                Object.assign(document.createElement('strong'), { textContent: found.reference }),
                Object.assign(document.createElement('span'), { textContent: found.title }),
                Object.assign(document.createElement('small'), { textContent: `${found.priorityLabel}, ${found.status.toLowerCase()}, ouvert depuis ${age}${found.late ? ', en retard' : ''}` }),
            );
            const offset = (this.element.clientWidth - this.size) / 2;
            this.tipTarget.style.left = `${offset + found.x}px`;
            this.tipTarget.style.top = `${found.y}px`;
            this.tipTarget.classList.toggle('is-below', found.y < 110);
        }
        if (this.still) this.draw(0);
    }

    leave() {
        this.hovered = null;
        this.tipTarget.hidden = true;
        if (this.still) this.draw(0);
    }

    open(event) {
        this.hover(event); // on a touch screen there is no mousemove before the click
        if (this.hovered) visit(this.hovered.url);
    }
}

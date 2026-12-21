/**
 * Auto-assignment animation, with the Web Animations API only (no library).
 *
 * 1. the carriage lifts and glows        4. the chosen avatar pulses
 * 2. the technicians appear              5. the carriage flies along a curve
 * 3. a light scans them, bars measure    6. a toast explains the choice
 *
 * About 1.5 s for one ticket, faster when several tickets follow each other.
 */
import { reducedMotion, wait } from './motion.js';
import { toast } from './toast.js';

const SVG = 'http://www.w3.org/2000/svg';

export async function playAssignments(assignments) {
    if (!assignments.length) return;
    if (reducedMotion()) {
        assignments.forEach((assignment) => toast(assignment.message, 'success'));
        return;
    }

    const speed = assignments.length === 1 ? 1 : Math.max(0.35, 0.8 - assignments.length * 0.05);
    const stage = new Stage(assignments[0].candidates);
    await stage.open(speed);
    for (const assignment of assignments) {
        await stage.play(assignment, speed);
        toast(assignment.message, 'success');
    }
    await wait(350 * speed);
    await stage.close();
}

/** The panel with the row of technicians. */
class Stage {
    constructor(candidates) {
        this.element = document.createElement('div');
        this.element.className = 'assign-stage';
        this.element.setAttribute('aria-hidden', 'true'); // the toasts carry the information

        this.cards = new Map();
        for (const candidate of candidates) {
            const card = document.createElement('div');
            card.className = 'assign-card';
            card.style.setProperty('--avatar', candidate.color);
            card.innerHTML = '<span class="avatar"></span><strong></strong><span class="load-bar"><span></span></span><span class="assign-badge">spécialité ✓</span>';
            card.querySelector('.avatar').textContent = candidate.initials;
            card.querySelector('strong').textContent = candidate.name;
            card.classList.toggle('is-away', !candidate.available);
            this.cards.set(candidate.id, card);
            this.element.append(card);
        }
        this.light = document.createElement('span');
        this.light.className = 'assign-light';
        this.element.append(this.light);
    }

    async open(speed) {
        document.body.append(this.element);
        await this.element.animate(
            [{ opacity: 0, transform: 'translate(-50%, 40px)' }, { opacity: 1, transform: 'translate(-50%, 0)' }],
            { duration: 220 * speed, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'forwards' },
        ).finished;
    }

    async close() {
        await this.element.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 220, fill: 'forwards' }).finished;
        this.element.remove();
    }

    async play(assignment, speed) {
        const carriage = document.getElementById(`ticket-${assignment.ticketId}`) ?? document.querySelector('.pass');
        carriage?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        carriage?.classList.add('is-lifted');

        await this.scan(assignment, speed);

        const chosen = this.cards.get(assignment.chosenId);
        chosen.classList.add('is-chosen');
        chosen.querySelector('.avatar').animate(
            [{ transform: 'scale(1)' }, { transform: 'scale(1.35)' }, { transform: 'scale(1.12)' }],
            { duration: 260 * speed, easing: 'ease-out', fill: 'forwards' },
        );
        await wait(170 * speed);
        await this.fly(carriage, this.destination(assignment.chosenId), chosen, speed);

        carriage?.classList.remove('is-lifted');
        carriage?.classList.add('is-gone');
        chosen.classList.remove('is-chosen');
        chosen.querySelector('.avatar').getAnimations().forEach((animation) => animation.cancel());
    }

    /** The light sweeps over the avatars while each bar grows to the real workload. */
    async scan({ candidates }, speed) {
        const heaviest = Math.max(1, ...candidates.map((candidate) => candidate.workload));
        candidates.forEach((candidate, index) => {
            const card = this.cards.get(candidate.id);
            card.classList.toggle('is-specialist', candidate.specialist && candidate.available);
            card.querySelector('.load-bar span').animate(
                [{ width: '0%' }, { width: `${(100 * candidate.workload) / heaviest}%` }],
                { duration: 380 * speed, delay: 70 * index * speed, easing: 'ease-out', fill: 'both' },
            );
        });
        await this.light.animate(
            [{ left: '-12%', opacity: 0 }, { opacity: 1, offset: 0.15 }, { opacity: 1, offset: 0.85 }, { left: '100%', opacity: 0 }],
            { duration: 560 * speed, easing: 'ease-in-out' },
        ).finished;
    }

    /** The technician's own metro line when it is on the screen, otherwise the avatar of the stage. */
    destination(technicianId) {
        const avatar = document.querySelector(`[data-technician-line="${technicianId}"] .avatar`);
        const box = avatar?.getBoundingClientRect();
        return box && box.top > 0 && box.bottom < window.innerHeight - 160 ? avatar : this.cards.get(technicianId).querySelector('.avatar');
    }

    /** A copy of the carriage follows a curve, and a colored track is drawn behind it. */
    async fly(carriage, target, card, speed) {
        if (!carriage) return;
        const start = center(carriage);
        const end = center(target);
        // Control point of the curve: above the middle, so the carriage takes off first
        const bend = { x: (start.x + end.x) / 2, y: Math.min(start.y, end.y) - 140 };
        const color = getComputedStyle(card).getPropertyValue('--avatar');
        const duration = 620 * speed;

        const svg = document.createElementNS(SVG, 'svg');
        svg.setAttribute('class', 'assign-trail');
        const path = document.createElementNS(SVG, 'path');
        path.setAttribute('d', `M${start.x} ${start.y}Q${bend.x} ${bend.y} ${end.x} ${end.y}`);
        path.setAttribute('stroke', color);
        svg.append(path);
        document.body.append(svg);
        const length = path.getTotalLength();
        path.style.strokeDasharray = length;
        path.animate([{ strokeDashoffset: length }, { strokeDashoffset: 0 }], { duration, easing: 'ease-in-out', fill: 'forwards' });

        const box = carriage.getBoundingClientRect();
        const clone = document.createElement('div');
        clone.className = `assign-clone ${[...carriage.classList].find((name) => name.startsWith('prio-')) ?? ''}`;
        clone.textContent = carriage.dataset.reference ?? carriage.querySelector('.pass-reference')?.textContent ?? '';
        clone.style.width = `${Math.min(box.width, 220)}px`;
        document.body.append(clone);

        const frames = Array.from({ length: 25 }, (_, step) => {
            const t = step / 24;
            const x = (1 - t) ** 2 * start.x + 2 * (1 - t) * t * bend.x + t ** 2 * end.x;
            const y = (1 - t) ** 2 * start.y + 2 * (1 - t) * t * bend.y + t ** 2 * end.y;
            return { transform: `translate(${x}px, ${y}px) translate(-50%, -50%) scale(${1 - 0.65 * t ** 2})`, opacity: t > 0.92 ? 0.2 : 1 };
        });
        await clone.animate(frames, { duration, easing: 'cubic-bezier(.5,0,.4,1)', fill: 'forwards' }).finished;

        clone.remove();
        svg.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 260, fill: 'forwards' }).finished.then(() => svg.remove());
    }
}

function center(element) {
    const box = element.getBoundingClientRect();
    return { x: box.left + box.width / 2, y: box.top + box.height / 2 };
}

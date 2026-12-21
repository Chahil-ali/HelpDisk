/**
 * The 3D scene: camera, light, mouse and animation loop.
 * It knows nothing about Symfony: the Stimulus controller gives it the data of /api/building
 * and receives events through the callbacks (onHover, onTicket, onFocus).
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { FLOOR_HEIGHT, Floor, Marker, Technician, glowTexture, roof, surroundings } from './models.js';

const ease = (t) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2);

export class BuildingScene {
    constructor(host, { zoom = false, onHover, onTicket, onFocus }) {
        this.host = host;
        this.on = { hover: onHover, ticket: onTicket, focus: onFocus };
        this.floors = new Map();
        this.markers = new Map();
        this.technicians = new Map();
        this.tweens = new Set();
        this.focused = null;
        this.glow = glowTexture();

        this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
        this.ratio = Math.min(window.devicePixelRatio, 2);
        this.renderer.setPixelRatio(this.ratio);
        this.renderer.shadowMap.enabled = true;
        this.renderer.shadowMap.type = THREE.PCFShadowMap;
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.toneMappingExposure = 1;
        this.canvas = this.renderer.domElement;
        this.canvas.setAttribute('aria-hidden', 'true'); // the floor buttons and the 2D plan say the same
        host.prepend(this.canvas);

        this.scene = new THREE.Scene();
        this.camera = new THREE.PerspectiveCamera(32, 1, 1, 200);
        this.controls = new OrbitControls(this.camera, this.canvas);
        this.controls.enablePan = false;
        this.controls.enableZoom = zoom;
        this.controls.enableDamping = true;
        this.controls.autoRotate = true;
        this.controls.autoRotateSpeed = 0.55;
        this.controls.minPolarAngle = 0.35;
        this.controls.maxPolarAngle = 1.5;
        this.canvas.style.touchAction = 'pan-y'; // a finger can still scroll the page
        this.controls.addEventListener('change', () => this.wake());

        this.addLight();
        this.listen();
    }

    addLight() {
        this.scene.add(new THREE.HemisphereLight(0xffffff, 0xdfe6e9, 1.6));
        const sun = new THREE.DirectionalLight(0xfff4e6, 2.4); // daylight sun, slightly warm
        sun.position.set(-24, 22, 28);
        sun.target.position.set(0, 7, 0);
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        sun.shadow.radius = 5;
        sun.shadow.bias = -0.0006;
        sun.shadow.normalBias = 0.05;
        Object.assign(sun.shadow.camera, { left: -26, right: 26, top: 26, bottom: -22, near: 5, far: 90 });
        const sky = new THREE.DirectionalLight(0xd6eef0, 0.5);
        sky.position.set(20, 16, -18);
        this.scene.add(sun, sun.target, sky);
    }

    // ---------- Data ----------

    /** Called at the start and at each refresh: only the differences are changed. */
    setData(data) {
        const shape = JSON.stringify(data.departments.map(({ id, desks }) => [id, desks.length]));
        if (shape !== this.shape) this.build(data, shape);

        data.departments.forEach(({ id, name, open }) => {
            const floor = this.floors.get(id);
            if (floor.name !== name || floor.open !== open) floor.write(name, open);
        });
        this.syncMarkers(data.tickets);
        this.syncTechnicians(data.technicians, data.tickets);
        this.showPeople();
        this.wake();
    }

    build({ departments, width, depth }, shape) {
        if (this.building) {
            this.clear(this.building);
            this.floors.clear();
            if (this.focused !== null) this.on.focus(this.focused = null);
        }
        this.shape = shape;
        this.size = { width, depth, height: departments.length * FLOOR_HEIGHT };
        this.building = new THREE.Group();
        departments.forEach((department, index) => {
            const floor = new Floor(department, index, width, depth);
            this.floors.set(department.id, floor);
            this.building.add(floor.group);
        });
        this.roof = roof(width, depth, departments.length);
        this.building.add(this.roof, surroundings(width, depth, departments.length));
        this.scene.add(this.building);
        this.resize();
        this.place(this.overviewPose());
    }

    syncMarkers(tickets) {
        const perDesk = {};
        const seen = new Set();
        for (const ticket of tickets) {
            const desk = `${ticket.departmentId}-${ticket.desk}`;
            const rank = perDesk[desk] = (perDesk[desk] ?? -1) + 1;
            seen.add(ticket.id);
            let marker = this.markers.get(ticket.id);
            if (marker) {
                marker.update(ticket, rank);
            } else {
                marker = new Marker(ticket, this.glow);
                this.markers.set(ticket.id, marker);
                this.scene.add(marker.group);
                this.tween(500, (t) => marker.group.scale.setScalar(Math.max(0.01, t)));
            }
            marker.group.position.set(ticket.x + rank * 0.45, this.floorY(ticket.departmentId), ticket.z);
        }
        for (const [id, marker] of this.markers) {
            if (seen.has(id)) continue;
            this.markers.delete(id);
            this.tween(350, (t) => marker.group.scale.setScalar(Math.max(0.01, 1 - t)), () => this.clear(marker.group));
        }
    }

    syncTechnicians(people, tickets) {
        const byId = new Map(tickets.map((ticket) => [ticket.id, ticket]));
        const crowd = {};
        people.forEach((person, index) => {
            let technician = this.technicians.get(person.id);
            const isNew = !technician;
            if (isNew) {
                technician = new Technician(person);
                this.technicians.set(person.id, technician);
                this.scene.add(technician.group);
            }

            const ticket = byId.get(this.ticketToVisit(technician, person, tickets, byId));
            const place = ticket ? `${ticket.departmentId}-${ticket.desk}` : 'hall';
            const rank = crowd[place] = (crowd[place] ?? -1) + 1;
            const spot = ticket
                ? new THREE.Vector3(ticket.x - 0.55 + rank * 0.7, this.floorY(ticket.departmentId) + 0.04, ticket.z + 1.45)
                // Without a ticket, they wait in front of the building
                : new THREE.Vector3(-4 + index * 1.3, -0.6, this.size.depth / 2 + 2.6);
            technician.floorId = ticket?.departmentId ?? null;

            if (isNew) technician.group.position.copy(spot);
            else if (!technician.spot.equals(spot)) technician.walk(this.route(technician.group.position, spot));
            technician.spot = spot;
        });

        for (const [id, technician] of this.technicians) {
            if (people.some((person) => person.id === id)) continue;
            this.clear(technician.group);
            this.technicians.delete(id);
        }
        this.owners = new Map(tickets.map((ticket) => [ticket.id, ticket.technicianId]));
    }

    /**
     * Normally the ticket in progress (person.ticketId, chosen by PHP). When a ticket has just been
     * given to this technician, they go and see it first, and stay there until their situation changes.
     */
    ticketToVisit(technician, person, tickets, byId) {
        const justAssigned = this.owners && tickets.find(({ id, technicianId }) => technicianId === person.id && this.owners.get(id) !== person.id);
        if (justAssigned) technician.visit = { id: justAssigned.id, instead: person.ticketId };

        const { visit } = technician;
        if (visit && byId.get(visit.id)?.technicianId === person.id && visit.instead === person.ticketId) return visit.id;
        technician.visit = null;
        return person.ticketId;
    }

    /** Same floor: straight on. Other floor: to the lift, up or down, then to the desk. */
    route(from, to) {
        if (Math.abs(from.y - to.y) < 0.5) return [to];
        const lift = this.size.width / 2 + 1.35;
        return [new THREE.Vector3(lift, from.y, 0), new THREE.Vector3(lift, to.y, 0), to];
    }

    floorY(id) {
        return this.floors.get(id).group.position.y;
    }

    // ---------- Camera ----------

    overviewPose() {
        const { width, height } = this.size;
        const half = Math.tan(THREE.MathUtils.degToRad(this.camera.fov / 2));
        // Far enough to see everything, in height and in width
        const distance = Math.max((height / 2 + 2.6) / half, (width / 2 + 5) / (half * this.camera.aspect)) + 5;
        const target = new THREE.Vector3(0, height / 2 - 1, 0);
        return { target, position: new THREE.Vector3().setFromSphericalCoords(distance, 1.49, 0.5).add(target) };
    }

    floorPose(id) {
        const half = Math.tan(THREE.MathUtils.degToRad(this.camera.fov / 2));
        const distance = Math.max(23, (this.size.width / 2 + 1.5) / (half * this.camera.aspect));
        // Keeps the side from which the user is looking
        const angle = this.controls.getAzimuthalAngle();
        const target = new THREE.Vector3(0, this.floorY(id) + 0.6, 0);
        return { target, position: new THREE.Vector3().setFromSphericalCoords(distance, 0.82, angle).add(target) };
    }

    place({ target, position }) {
        this.controls.target.copy(target);
        this.camera.position.copy(position);
        this.controls.update();
    }

    /** Flies to a floor, or back to the whole building when id is null. */
    focus(id) {
        if (id === this.focused || (id !== null && !this.floors.has(id))) return;
        this.focused = id;
        this.hover(null);
        this.controls.autoRotate = false;
        this.controls.enabled = false;

        const from = { position: this.camera.position.clone(), target: this.controls.target.clone() };
        const to = id === null ? this.overviewPose() : this.floorPose(id);
        const fades = [...this.floors.values()].map((floor) => ({ floor, from: floor.opacity, to: this.opacityFor(floor) }));
        const roofMaterial = this.roof.userData.material;
        const roofFrom = roofMaterial.opacity;
        const roofTo = id === null ? 1 : 0;
        this.showPeople();

        this.cancelFlight?.();
        this.cancelFlight = this.tween(1250, (t) => {
            const e = ease(t);
            this.camera.position.lerpVectors(from.position, to.position, e);
            this.controls.target.lerpVectors(from.target, to.target, e);
            this.camera.lookAt(this.controls.target);
            fades.forEach((fade) => fade.floor.setOpacity(fade.from + (fade.to - fade.from) * e));
            // Seen from above, the ceiling lights would hide the desks
            this.floors.get(id)?.setCeiling(1 - e);
            if (id === null) this.floors.forEach((floor) => floor.setCeiling(Math.max(floor.ceiling, e)));
            roofMaterial.opacity = roofFrom + (roofTo - roofFrom) * e;
            this.roof.visible = roofMaterial.opacity > 0.01;
            this.roof.children.forEach((mesh) => { mesh.castShadow = roofTo === 1; });
        }, () => {
            this.controls.enabled = true;
            this.controls.autoRotate = this.focused === null;
            this.controls.update();
        });
        this.on.focus(id);
    }

    /** Floors above disappear (they would hide the desks), floors below stay as a ghost. */
    opacityFor(floor) {
        if (this.focused === null || this.focused === floor.id) return 1;
        return floor.group.position.y > this.floorY(this.focused) ? 0 : 0.14;
    }

    /** With a floor in focus, only its tickets and its technicians are shown. */
    showPeople() {
        for (const { group, ticket } of this.markers.values()) {
            group.visible = this.focused === null || ticket.departmentId === this.focused;
        }
        for (const { group, floorId } of this.technicians.values()) {
            group.visible = this.focused === null || floorId === this.focused;
        }
    }

    // ---------- Mouse ----------

    listen() {
        this.raycaster = new THREE.Raycaster();
        this.abort = new AbortController(); // removes every listener at once in dispose()
        const { signal } = this.abort;
        this.canvas.addEventListener('pointermove', (event) => {
            this.pointer = event;
            this.wake();
        }, { signal });
        this.canvas.addEventListener('pointerleave', () => {
            this.pointer = null;
            this.hover(null);
        }, { signal });
        this.canvas.addEventListener('pointerdown', (event) => { this.down = event; }, { signal });
        this.canvas.addEventListener('click', (event) => this.click(event), { signal });
        document.addEventListener('visibilitychange', () => this.wake(), { signal });
        window.addEventListener('modal:closed', () => this.wake(), { signal });

        this.resizer = new ResizeObserver(() => this.resize());
        this.resizer.observe(this.host);
        this.watcher = new IntersectionObserver(([entry]) => {
            this.onScreen = entry.isIntersecting;
            this.wake();
        });
        this.watcher.observe(this.host);
    }

    click(event) {
        // The end of a rotation is not a click
        if (this.down && Math.hypot(event.clientX - this.down.clientX, event.clientY - this.down.clientY) > 6) return;
        const hit = this.pick(event);
        if (hit?.ticket) this.on.ticket(hit.ticket);
        else if (hit) this.focus(hit.floorId);
    }

    /** What is under the mouse? A ticket, a floor, or nothing. */
    pick({ clientX, clientY }) {
        const box = this.canvas.getBoundingClientRect();
        const point = new THREE.Vector2(((clientX - box.left) / box.width) * 2 - 1, 1 - ((clientY - box.top) / box.height) * 2);
        this.raycaster.setFromCamera(point, this.camera);

        // Markers first: they are inside the floors
        const markers = [...this.markers.values()].filter(({ group }) => group.visible).map(({ hitBox }) => hitBox);
        const [marker] = this.raycaster.intersectObjects(markers, false);
        if (marker) {
            const { ticket } = this.markers.get(marker.object.userData.ticketId);
            return { ticket, floorId: ticket.departmentId };
        }
        const floors = [...this.floors.values()].filter(({ opacity }) => opacity > 0.5).map(({ hitBox }) => hitBox);
        const [floor] = this.raycaster.intersectObjects(floors, false);
        return floor ? { floorId: floor.object.userData.floorId } : null;
    }

    hover(hit) {
        for (const floor of this.floors.values()) floor.highlight(floor.id === hit?.floorId && this.focused === null);
        this.hovered = hit?.ticket?.id ?? null;
        this.canvas.style.cursor = hit && (hit.ticket || hit.floorId !== this.focused) ? 'pointer' : 'grab';
        this.on.hover(hit && { ...hit, floor: this.floors.get(hit.floorId), x: this.pointer.clientX, y: this.pointer.clientY });
        this.wake();
    }

    // ---------- Animation loop ----------

    /** Calls step(0…1) during "duration" ms. Returns a function that cancels the animation. */
    tween(duration, step, done) {
        const tween = { start: null, duration, step, done };
        this.tweens.add(tween);
        this.wake();
        return () => this.tweens.delete(tween);
    }

    /** Asks for one more image. The loop stops by itself when nothing moves. */
    wake() {
        if (!this.frame && !this.disposed) this.frame = requestAnimationFrame(this.render);
    }

    render = (time) => {
        this.frame = null;
        // Out of the screen, hidden tab or ticket window open: no drawing at all
        if (!this.onScreen || document.hidden || document.querySelector('dialog[open]')) {
            this.last = null;
            return;
        }
        const elapsed = time - (this.last ?? time);
        const delta = Math.min(0.05, elapsed / 1000);
        this.last = time;
        this.adapt(elapsed);

        for (const tween of this.tweens) {
            tween.start ??= time;
            const t = Math.min(1, (time - tween.start) / tween.duration);
            tween.step(t);
            if (t === 1) {
                this.tweens.delete(tween);
                tween.done?.();
            }
        }
        if (this.pointer && this.controls.enabled) this.trackPointer();

        let moving = this.tweens.size > 0 || this.controls.autoRotate;
        for (const marker of this.markers.values()) {
            if (!marker.group.visible) continue;
            marker.animate(time, marker.ticket.id === this.hovered);
            moving ||= marker.ticket.priority === 4;
        }
        for (const technician of this.technicians.values()) moving = technician.animate(time, delta) || moving;
        if (this.controls.enabled) this.controls.update(delta);

        this.renderer.render(this.scene, this.camera);
        if (moving) this.wake();
        else this.last = null;
    };

    /** The camera turns, so what is under a still mouse can change too. */
    trackPointer() {
        const hit = this.pick(this.pointer);
        const key = [hit?.ticket?.id, hit?.floorId, this.pointer.clientX, this.pointer.clientY].join();
        if (key === this.pointerKey) return;
        this.pointerKey = key;
        this.hover(hit);
    }

    /** Slow computer: a lower resolution is better than a jerky image. */
    adapt(elapsed) {
        if (elapsed <= 0 || elapsed > 500) return;
        this.average = this.average ? this.average * 0.95 + elapsed * 0.05 : elapsed;
        if (this.average > 45 && this.ratio > 0.75) {
            this.ratio = Math.max(0.75, this.ratio - 0.25);
            this.average = null;
            this.renderer.setPixelRatio(this.ratio);
            this.resize();
        }
    }

    resize() {
        const { clientWidth: width, clientHeight: height } = this.canvas; // its size comes from building.css
        if (!width || !height) return;
        this.renderer.setSize(width, height, false);
        this.camera.aspect = width / height;
        this.camera.updateProjectionMatrix();
        this.wake();
    }

    // ---------- End ----------

    /** Removes an object and frees its memory on the graphics card. */
    clear(object) {
        object.removeFromParent();
        object.traverse((child) => {
            child.geometry?.dispose();
            if (child.material) {
                if (child.material.map !== this.glow) child.material.map?.dispose();
                child.material.dispose();
            }
            if (child.isInstancedMesh) child.dispose();
        });
    }

    dispose() {
        this.disposed = true;
        cancelAnimationFrame(this.frame);
        this.abort.abort();
        this.resizer.disconnect();
        this.watcher.disconnect();
        this.controls.dispose();
        this.clear(this.scene);
        this.glow.dispose();
        this.renderer.dispose();
        this.renderer.forceContextLoss(); // browsers allow few WebGL contexts: give it back at once
        this.canvas.remove();
    }
}

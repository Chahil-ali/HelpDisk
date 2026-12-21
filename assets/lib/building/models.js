/**
 * The objects of the 3D building, all made of simple Three.js shapes (no external model).
 */
import * as THREE from 'three';

export const FLOOR_HEIGHT = 3.5;
const SLAB = 0.72; // thick enough to carry the name of the department
const FONT = '"Instrument Sans Variable", system-ui, sans-serif';

/** One floor: slab, glass walls, desks, warm ceiling lights and its name on the four sides. */
export class Floor {
    constructor(department, index, width, depth) {
        this.id = department.id;
        this.group = new THREE.Group();
        this.group.position.y = index * FLOOR_HEIGHT;
        this.materials = [];
        this.opacity = 1;

        this.slabMaterial = this.material(new THREE.MeshStandardMaterial({ color: 0x2c4148, roughness: 0.85 }));
        const slab = new THREE.Mesh(new THREE.BoxGeometry(width + 0.7, SLAB, depth + 0.7), this.slabMaterial);
        slab.position.y = -SLAB / 2;
        this.add(slab, true);

        const carpet = new THREE.Mesh(
            new THREE.BoxGeometry(width, 0.04, depth),
            this.material(new THREE.MeshStandardMaterial({ color: 0xe3e8ec, roughness: 1 })),
        );
        carpet.position.y = 0.02;
        this.add(carpet, false);

        this.addGlass(width, depth);
        this.addDesks(department.desks);
        this.addLights(width);
        this.addSigns(department, width, depth);

        // Invisible box used by the mouse
        this.hitBox = new THREE.Mesh(
            new THREE.BoxGeometry(width + 0.7, FLOOR_HEIGHT, depth + 0.7),
            new THREE.MeshBasicMaterial({ visible: false }),
        );
        this.hitBox.position.y = FLOOR_HEIGHT / 2 - SLAB;
        this.hitBox.userData.floorId = department.id;
        this.group.add(this.hitBox);
    }

    /** Remembers the normal opacity of a material, so that the floor can fade. */
    material(material) {
        material.userData.opacity = material.opacity;
        material.userData.transparent = material.transparent;
        this.materials.push(material);
        return material;
    }

    add(mesh, castShadow) {
        mesh.castShadow = castShadow;
        mesh.userData.castShadow = castShadow;
        mesh.receiveShadow = true;
        this.group.add(mesh);
    }

    addGlass(width, depth) {
        const height = FLOOR_HEIGHT - SLAB;
        this.glassMaterial = this.material(new THREE.MeshStandardMaterial({
            color: 0xbfe0e3, transparent: true, opacity: 0.14, roughness: 0.1, side: THREE.DoubleSide, depthWrite: false,
        }));
        const glass = new THREE.Mesh(new THREE.BoxGeometry(width, height, depth), this.glassMaterial);
        glass.position.y = height / 2;
        this.group.add(glass);

        // Window frames: vertical bars all around
        const bars = [];
        const barAt = (x, z) => bars.push(new THREE.Matrix4().makeTranslation(x, height / 2, z));
        for (let i = 0; i <= 6; i++) [-1, 1].forEach((side) => barAt((i / 6 - 0.5) * width, (side * depth) / 2));
        for (let i = 1; i < 4; i++) [-1, 1].forEach((side) => barAt((side * width) / 2, (i / 4 - 0.5) * depth));
        const frame = this.material(new THREE.MeshStandardMaterial({ color: 0x93a3ad, roughness: 0.6 }));
        this.add(instances(new THREE.BoxGeometry(0.09, height, 0.09), frame, bars), false);
    }

    addDesks(desks) {
        const at = (dx, y, dz) => desks.map((desk) => new THREE.Matrix4().makeTranslation(desk.x + dx, y, desk.z + dz));
        const wood = this.material(new THREE.MeshStandardMaterial({ color: 0xd9a877, roughness: 0.7 }));
        const dark = this.material(new THREE.MeshStandardMaterial({ color: 0x2b3a44, roughness: 0.6 }));
        const screen = this.material(new THREE.MeshStandardMaterial({ color: 0x15212b, emissive: 0x6ccfc6, emissiveIntensity: 0.45 }));
        const chair = this.material(new THREE.MeshStandardMaterial({ color: 0x0e5c66, roughness: 0.8 }));

        this.add(instances(new THREE.BoxGeometry(1.6, 0.09, 0.8), wood, at(0, 0.74, 0)), true);
        this.add(instances(new THREE.BoxGeometry(0.1, 0.72, 0.7), dark, [...at(-0.7, 0.36, 0), ...at(0.7, 0.36, 0)]), false);
        this.add(instances(new THREE.BoxGeometry(0.72, 0.44, 0.05), dark, at(0, 1.08, -0.2)), true);
        this.add(instances(new THREE.PlaneGeometry(0.64, 0.36), screen, at(0, 1.08, -0.17)), false);
        this.add(instances(new THREE.BoxGeometry(0.5, 0.08, 0.5), chair, at(0, 0.46, 0.72)), true);
        this.add(instances(new THREE.BoxGeometry(0.5, 0.5, 0.07), chair, at(0, 0.78, 0.95)), true);
    }

    /** Warm strips under the ceiling: bright boxes, not real lights, so it stays fast. */
    addLights(width) {
        // Not in this.materials: setCeiling() controls it
        this.strip = new THREE.MeshBasicMaterial({ color: 0xfff3dc, transparent: true });
        this.ceiling = 1;
        const places = [-1.6, 1.6].map((z) => new THREE.Matrix4().makeTranslation(0, FLOOR_HEIGHT - SLAB - 0.05, z));
        this.add(instances(new THREE.BoxGeometry(width * 0.82, 0.06, 0.22), this.strip, places), false);
    }

    addSigns({ name, open }, width, depth) {
        const [long, short] = [width + 0.7, depth + 0.7];
        this.signs = [[long, short, 0], [long, short, Math.PI], [short, long, Math.PI / 2], [short, long, -Math.PI / 2]].map(([length, across, angle]) => {
            const canvas = document.createElement('canvas');
            canvas.width = 1536;
            canvas.height = Math.round((1536 * SLAB) / length);
            const texture = new THREE.CanvasTexture(canvas);
            texture.colorSpace = THREE.SRGBColorSpace;
            texture.anisotropy = 8;
            const material = this.material(new THREE.MeshBasicMaterial({ map: texture, transparent: true, depthWrite: false }));
            const sign = new THREE.Mesh(new THREE.PlaneGeometry(length, SLAB), material);
            sign.rotation.y = angle;
            sign.position.set(Math.sin(angle) * (across / 2 + 0.01), -SLAB / 2, Math.cos(angle) * (across / 2 + 0.01));
            this.group.add(sign);
            return { canvas, texture };
        });
        this.write(name, open);
    }

    write(name, open) {
        this.name = name;
        this.open = open;
        for (const { canvas, texture } of this.signs) {
            const ctx = canvas.getContext('2d');
            const { width, height } = canvas;
            ctx.clearRect(0, 0, width, height);
            ctx.textBaseline = 'middle';
            ctx.font = `700 ${height * 0.62}px ${FONT}`;
            ctx.textAlign = 'left';
            ctx.fillStyle = '#ffffff';
            ctx.fillText(name, height * 0.5, height * 0.54);
            ctx.textAlign = 'right';
            ctx.fillStyle = open ? '#6ccfc6' : '#93b3b8';
            ctx.fillText(open ? `${open} ticket${open > 1 ? 's' : ''}` : 'aucun ticket', width - height * 0.5, height * 0.54);
            texture.needsUpdate = true;
        }
    }

    setCeiling(value) {
        this.ceiling = value;
        this.strip.opacity = value * this.opacity;
    }

    highlight(on) {
        this.slabMaterial.emissive.set(on ? 0x2b8590 : 0x000000);
        this.slabMaterial.emissiveIntensity = on ? 0.55 : 0;
        this.glassMaterial.color.set(on ? 0x8fd3cc : 0xbfe0e3);
    }

    setOpacity(value) {
        this.opacity = value;
        this.group.visible = value > 0.01;
        for (const material of this.materials) {
            material.opacity = material.userData.opacity * value;
            const transparent = material.userData.transparent || value < 1;
            if (material.transparent !== transparent) {
                material.transparent = transparent;
                material.needsUpdate = true;
            }
        }
        this.setCeiling(this.ceiling);
        // A transparent floor must not darken the one below
        this.group.children.forEach((mesh) => { mesh.castShadow = value > 0.9 && Boolean(mesh.userData.castShadow); });
    }
}

/** A ticket: a glowing ball on a thin pin above the desk. */
export class Marker {
    constructor(ticket, glow) {
        this.group = new THREE.Group();
        this.ball = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), new THREE.MeshBasicMaterial());
        this.pin = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 1, 6), new THREE.MeshBasicMaterial({ color: 0x5b6875 }));
        this.aura = new THREE.Sprite(new THREE.SpriteMaterial({ map: glow, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending }));
        this.halo = new THREE.Mesh(new THREE.TorusGeometry(0.62, 0.055, 8, 36), new THREE.MeshBasicMaterial({ color: 0xc93535 }));
        this.halo.rotation.x = Math.PI / 2;
        // Bigger than the ball: easy to click
        this.hitBox = new THREE.Mesh(new THREE.SphereGeometry(0.62, 8, 6), new THREE.MeshBasicMaterial({ visible: false }));
        this.group.add(this.ball, this.pin, this.aura, this.halo, this.hitBox);
        this.update(ticket, 0);
    }

    update(ticket, rank) {
        this.ticket = ticket;
        this.radius = 0.2 + ticket.priority * 0.045;
        const height = 1.75 + (rank % 2) * 0.45;
        this.ball.material.color.set(ticket.color);
        this.ball.scale.setScalar(this.radius);
        this.ball.position.y = this.hitBox.position.y = this.aura.position.y = this.halo.position.y = height;
        this.pin.scale.y = height - 1.3;
        this.pin.position.y = 1.3 + (height - 1.3) / 2;
        this.aura.material.color.set(ticket.color);
        this.aura.scale.setScalar(this.radius * 7);
        this.halo.visible = ticket.late;
        this.hitBox.userData.ticketId = ticket.id;
    }

    /** Only urgent tickets move, so the eye goes to them. */
    animate(time, hovered) {
        const pulse = this.ticket.priority === 4 ? 1 + 0.22 * Math.sin(time / 260) : 1;
        const scale = pulse * (hovered ? 1.4 : 1);
        this.ball.scale.setScalar(this.radius * scale);
        this.aura.scale.setScalar(this.radius * 7 * scale * pulse);
    }
}

/** A technician: a small capsule person in their own color, with their initials above. */
export class Technician {
    constructor({ color, initials }) {
        this.group = new THREE.Group();
        this.body = new THREE.Group();
        const body = new THREE.Mesh(
            new THREE.CapsuleGeometry(0.27, 0.62, 6, 14),
            new THREE.MeshStandardMaterial({ color, roughness: 0.55, emissive: color, emissiveIntensity: 0.25 }),
        );
        body.position.y = 0.6;
        const head = new THREE.Mesh(new THREE.SphereGeometry(0.21, 16, 12), new THREE.MeshStandardMaterial({ color: 0xffe0c2, roughness: 0.8 }));
        head.position.y = 1.36;
        body.castShadow = head.castShadow = true;
        this.body.add(body, head);

        const badge = new THREE.Sprite(new THREE.SpriteMaterial({ map: badgeTexture(initials, color), transparent: true, depthWrite: false }));
        badge.position.y = 2.02;
        badge.scale.setScalar(0.72);
        this.group.add(this.body, badge);
        this.route = [];
    }

    /** Walks through the points one after the other, in about 4.5 seconds at most. */
    walk(points) {
        this.route = points.map((point) => point.clone());
        let length = 0;
        points.reduce((from, to) => {
            length += from.distanceTo(to);
            return to;
        }, this.group.position);
        this.speed = Math.max(4.5, length / 4.5);
    }

    /** Returns true while the technician is walking. */
    animate(time, delta) {
        const target = this.route[0];
        if (!target) return false;
        const way = target.clone().sub(this.group.position);
        const inLift = Math.abs(way.y) > 0.5;
        const step = this.speed * delta;
        if (way.length() <= step) {
            this.group.position.copy(target);
            this.route.shift();
        } else {
            if (!inLift) this.body.rotation.y = Math.atan2(way.x, way.z);
            this.group.position.addScaledVector(way.normalize(), step);
        }
        // Little steps, except in the lift
        this.body.position.y = !inLift && this.route.length ? Math.abs(Math.sin(time / 70)) * 0.09 : 0;
        return true;
    }
}

/** Ground, trees and glass lift. */
export function surroundings(width, depth, floors) {
    const group = new THREE.Group();
    const height = floors * FLOOR_HEIGHT;

    // A round piece of land, like an architect's model: the evening sky stays visible around it
    const ground = new THREE.Mesh(new THREE.CylinderGeometry(18, 17.2, 1, 64), new THREE.MeshStandardMaterial({ color: 0x86b08f, roughness: 1 }));
    ground.position.y = -SLAB - 0.5;
    ground.receiveShadow = true;
    const square = new THREE.Mesh(new THREE.BoxGeometry(width + 9, 0.12, depth + 9), new THREE.MeshStandardMaterial({ color: 0xd3d9de, roughness: 1 }));
    square.position.y = -SLAB + 0.02;
    square.receiveShadow = true;
    group.add(ground, square);

    const spots = [[-13, 6], [-14, -3], [14.5, 4], [14, -7], [-10, 11], [12, 11.5], [-6, -12], [8, -12]];
    const at = (y) => spots.map(([x, z]) => new THREE.Matrix4().makeTranslation(x, y - SLAB, z));
    const leaves = instances(new THREE.ConeGeometry(1.25, 2.9, 7), new THREE.MeshStandardMaterial({ color: 0x3e8a62, roughness: 1, flatShading: true }), at(2.6));
    const trunks = instances(new THREE.CylinderGeometry(0.16, 0.2, 1.3, 6), new THREE.MeshStandardMaterial({ color: 0x5b4238 }), at(0.65));
    leaves.castShadow = true;
    group.add(leaves, trunks);

    // Technicians use this lift to change floor
    const lift = new THREE.Mesh(
        new THREE.BoxGeometry(1.9, height, 2.2),
        new THREE.MeshStandardMaterial({ color: 0xbfe0e3, transparent: true, opacity: 0.2, depthWrite: false }),
    );
    lift.position.set(width / 2 + 1.35, height / 2 - SLAB, 0);
    const edges = new THREE.LineSegments(new THREE.EdgesGeometry(lift.geometry), new THREE.LineBasicMaterial({ color: 0x93a3ad }));
    edges.position.copy(lift.position);
    group.add(lift, edges);

    return group;
}

export function roof(width, depth, floors) {
    const group = new THREE.Group();
    const material = new THREE.MeshStandardMaterial({ color: 0x2c4148, roughness: 0.85, transparent: true });
    const plate = new THREE.Mesh(new THREE.BoxGeometry(width + 0.7, 0.3, depth + 0.7), material);
    const machine = new THREE.Mesh(new THREE.BoxGeometry(3, 1.1, 2.2), material);
    machine.position.set(-3.5, 0.7, -1.5);
    plate.castShadow = machine.castShadow = true;
    group.add(plate, machine);
    group.position.y = floors * FLOOR_HEIGHT - SLAB + 0.15;
    group.userData.material = material;
    return group;
}

/** Soft round light, drawn once and shared by every marker. */
export function glowTexture() {
    const canvas = Object.assign(document.createElement('canvas'), { width: 128, height: 128 });
    const ctx = canvas.getContext('2d');
    const gradient = ctx.createRadialGradient(64, 64, 0, 64, 64, 64);
    gradient.addColorStop(0, 'rgb(255 255 255 / .85)');
    gradient.addColorStop(0.3, 'rgb(255 255 255 / .32)');
    gradient.addColorStop(1, 'rgb(255 255 255 / 0)');
    ctx.fillStyle = gradient;
    ctx.fillRect(0, 0, 128, 128);
    return new THREE.CanvasTexture(canvas);
}

function badgeTexture(initials, color) {
    const canvas = Object.assign(document.createElement('canvas'), { width: 128, height: 128 });
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#15212b';
    ctx.strokeStyle = color;
    ctx.lineWidth = 10;
    ctx.beginPath();
    ctx.arc(64, 64, 56, 0, 2 * Math.PI);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = '#fff';
    ctx.font = `700 50px ${FONT}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(initials, 64, 68);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

/** Many copies of one shape, drawn in a single call. */
function instances(geometry, material, matrices) {
    const mesh = new THREE.InstancedMesh(geometry, material, matrices.length);
    matrices.forEach((matrix, i) => mesh.setMatrixAt(i, matrix));
    return mesh;
}

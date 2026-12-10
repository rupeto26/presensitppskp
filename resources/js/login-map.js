const BASE_ALPHA = 0.35;
const MAP_SHIFT = 16;
const CENTER = { x: 0, y: 0 };

export function introPlan({ reducedMotion, hasErrors, splashSeen, isPasswordPage }) {
    const bloom = !reducedMotion && !hasErrors;
    return { splash: bloom && !splashSeen && !isPasswordPage, bloom };
}

export function particleCount(viewportWidth) {
    return viewportWidth < 640 ? 12 : 24;
}

function bindIntro(card, motion) {
    if (card.dataset.intro === 'off' || document.hidden || document.activeElement !== document.body
        || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') return;

    const fields = [...card.querySelectorAll('input:not([type="hidden"])')];
    const firstPaint = performance.getEntriesByName('first-contentful-paint')[0];
    if (fields.some((field) => field.value) || (firstPaint && performance.now() - firstPaint.startTime > 200)) return;

    const splash = document.querySelector('.auth-splash');
    const canMove = typeof card.animate === 'function';
    let splashSeen = true;
    try {
        splashSeen = sessionStorage.getItem('presensi-splash') !== null;
    } catch {
        // If storage is unavailable, the splash cannot be limited to once per tab.
    }
    const plan = introPlan({
        reducedMotion: motion.matches || !canMove,
        hasErrors: false,
        splashSeen,
        isPasswordPage: card.dataset.intro === 'password',
    });

    function focusUsername() {
        if (document.activeElement === document.body && window.matchMedia('(pointer: fine)').matches) {
            card.querySelector('[name="username"]')?.focus({ preventScroll: true });
        }
    }

    if (!plan.bloom) {
        focusUsername();
        return;
    }

    const listeners = new AbortController();
    const capture = { capture: true, signal: listeners.signal };
    const animations = [];
    const easing = 'cubic-bezier(.2,.8,.2,1)';

    function animate(element, keyframes, options) {
        const animation = element.animate(keyframes, { fill: 'both', ...options });
        animations.push(animation);
        return animation;
    }

    function finish(autofocus = false) {
        listeners.abort();
        if (splash) splash.hidden = true;
        animations.splice(0).forEach((animation) => animation.cancel());
        card.classList.remove('auth-blooming');
        if (autofocus) focusUsername();
    }

    function bloom() {
        if (splash) splash.hidden = true;
        const badge = card.querySelector('.auth-badge');
        const surface = card.querySelector('.auth-card-surface');
        const content = card.querySelector('.auth-card-content');
        const bounds = badge.getBoundingClientRect();
        const x = (document.documentElement.clientWidth - bounds.width) / 2 - bounds.left;
        const y = (window.innerHeight - bounds.height) / 2 - bounds.top;
        const radius = Math.ceil(Math.hypot(surface.offsetWidth / 2, surface.offsetHeight));
        const pop = 260;
        const travel = 320;
        const reveal = 420;

        card.classList.add('auth-blooming');
        animate(badge, [
            { transform: `translate(${x}px, ${y}px) scale(.6)`, easing },
            { transform: `translate(${x}px, ${y}px) scale(1)`, offset: pop / (pop + travel), easing },
            { transform: 'none' },
        ], { duration: pop + travel });
        animate(content, [{ opacity: 0 }, { opacity: 1 }], {
            delay: pop + 160, duration: 160, easing,
        });
        animate(surface, [
            { clipPath: 'circle(0 at center top)' },
            { clipPath: `circle(${radius}px at center top)` },
        ], { delay: pop, duration: reveal, easing }).onfinish = () => finish(true);
    }

    document.addEventListener('keydown', () => finish(), capture);
    document.addEventListener('focusin', () => finish(), capture);
    document.addEventListener('pointerdown', (event) => {
        if (!splash?.contains(event.target)) finish();
    }, capture);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) finish();
    }, capture);
    window.addEventListener('pagehide', () => finish(), capture);
    window.addEventListener('resize', () => finish(), capture);
    window.addEventListener('scroll', () => finish(), capture);
    motion.addEventListener('change', () => finish(), capture);

    if (plan.splash && splash) {
        try {
            sessionStorage.setItem('presensi-splash', '1');
        } catch {
            bloom();
            return;
        }
        const hold = 440;
        const progress = splash.querySelector('.auth-splash-progress');
        splash.hidden = false;
        animate(progress, [{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: hold });
        const fade = animate(splash, [{ opacity: 1 }, { opacity: 0 }], { delay: hold, duration: 200 });
        fade.onfinish = bloom;
        splash.addEventListener('click', () => {
            fade.onfinish = null;
            fade.cancel();
            bloom();
        }, capture);
    } else {
        bloom();
    }
}

function bindParticles(lights, motion) {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    if (!context) return;

    const particles = Array.from({ length: 24 }, () => ({
        x: Math.random(),
        start: Math.random(),
        period: 14000 + Math.random() * 12000,
        radius: 1 + Math.random(),
        alpha: 0.25 + Math.random() * 0.35,
    }));
    let frame;
    let previous;
    let elapsed = 0;

    function draw(now) {
        if (previous !== undefined) elapsed += Math.min(now - previous, 50);
        previous = now;
        const width = lights.clientWidth;
        const height = lights.clientHeight;
        const ratio = Math.min(window.devicePixelRatio, 2);
        const pixelWidth = Math.round(width * ratio);
        const pixelHeight = Math.round(height * ratio);
        if (canvas.width !== pixelWidth) canvas.width = pixelWidth;
        if (canvas.height !== pixelHeight) canvas.height = pixelHeight;
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
        context.clearRect(0, 0, width, height);
        context.fillStyle = '#fdd000';

        const count = particleCount(window.innerWidth);
        for (let index = 0; index < count; index++) {
            const particle = particles[index];
            const phase = (particle.start + elapsed / particle.period) % 1;
            const x = particle.x * width + 6 * Math.sin(phase * 2 * Math.PI);
            const y = (1 - phase) * (height + 4) - 2;
            context.globalAlpha = particle.alpha;
            context.beginPath();
            context.arc(x, y, particle.radius, 0, 2 * Math.PI);
            context.fill();
        }
        frame = requestAnimationFrame(draw);
    }

    function update() {
        cancelAnimationFrame(frame);
        previous = undefined;
        if (motion.matches) canvas.remove();
        if (motion.matches || document.hidden) return;
        lights.append(canvas);
        frame = requestAnimationFrame(draw);
    }

    motion.addEventListener('change', update);
    document.addEventListener('visibilitychange', update);
    update();
}

function clampUnit(value) {
    return Math.max(0, Math.min(1, value));
}

export function parallaxModes({ reducedMotion, needsOrientationPermission }) {
    return {
        pointer: !reducedMotion,
        orientation: !reducedMotion && !needsOrientationPermission,
    };
}

export function parallaxOffset({ x, y }, max) {
    return { x: (1 - 2 * clampUnit(x)) * max, y: (1 - 2 * clampUnit(y)) * max };
}

export function orientationToPointer({ gamma, beta }) {
    return {
        x: clampUnit(0.5 + (gamma ?? 0) / 40),
        y: clampUnit(0.5 + ((beta ?? 45) - 45) / 40),
    };
}

export function geoToMap(lat, lon) {
    return { x: (lon - 94.6) * 10, y: (6.4 - lat) * 10 };
}

export function parseDots(svgText) {
    const dots = [];

    for (const [tag] of svgText.matchAll(/<circle\b[^>]*>/g)) {
        const x = Number(tag.match(/\scx\s*=\s*(['"])([^'"]+)\1/)?.[2]);
        const y = Number(tag.match(/\scy\s*=\s*(['"])([^'"]+)\1/)?.[2]);
        if (Number.isFinite(x) && Number.isFinite(y)) dots.push({ x, y });
    }

    return dots;
}

export function spotlight(distancePx, radiusPx) {
    const progress = Math.max(0, Math.min(1, 1 - distancePx / radiusPx));
    const strength = progress * progress * (3 - 2 * progress);

    return { scale: 1 + strength, alpha: BASE_ALPHA + (1 - BASE_ALPHA) * strength };
}

function bindOfficeLabel(office) {
    const button = office.querySelector('button');
    const label = office.querySelector('.auth-map-label');
    let hovered = false;
    let pinned = false;

    function show(open) {
        label.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
    }

    function close() {
        pinned = false;
        show(false);
    }

    office.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'touch') return;
        hovered = true;
        show(true);
    });
    office.addEventListener('pointerleave', () => {
        hovered = false;
        if (!pinned && !button.matches(':focus-visible')) close();
    });
    button.addEventListener('focus', () => {
        if (button.matches(':focus-visible')) show(true);
    });
    button.addEventListener('blur', () => {
        if (!hovered) close();
    });
    button.addEventListener('click', () => {
        pinned = !pinned;
        show(pinned);
    });
    document.addEventListener('click', (event) => {
        if (!office.contains(event.target)) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
    });
}

function bindMapEffects(backdrop, map, office, card) {
    const image = map.querySelector('img');
    const marker = office.querySelector('button');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const coarsePointer = window.matchMedia('(pointer: coarse)');
    const needsOrientationPermission = typeof window.DeviceOrientationEvent?.requestPermission === 'function';
    const pageStyle = backdrop.parentElement.style;
    const canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    let context;
    let dotsRequest;
    let dots;
    let pointer;
    let highlighted = false;
    let frame;
    let idleTimer;
    let fadeStart;
    let target = CENTER;
    let current = CENTER;

    function currentParallaxModes() {
        return parallaxModes({ reducedMotion: motion.matches, needsOrientationPermission });
    }

    function scheduleFrame() {
        if (frame === undefined) frame = requestAnimationFrame(updateFrame);
    }

    function moveTo(offset) {
        if (offset.x === target.x && offset.y === target.y) return;
        target = offset;
        scheduleFrame();
    }

    function updateFrame(now) {
        frame = undefined;
        const dx = target.x - current.x;
        const dy = target.y - current.y;
        if (dx || dy) {
            current = Math.max(Math.abs(dx), Math.abs(dy)) < 0.05 ? target : {
                x: current.x + dx * 0.08,
                y: current.y + dy * 0.08,
            };
            pageStyle.setProperty('--auth-parallax-x', `${current.x}px`);
            pageStyle.setProperty('--auth-parallax-y', `${current.y}px`);
        }

        if (canvas.isConnected && (pointer || highlighted)) draw(now);

        if (current.x !== target.x || current.y !== target.y || (pointer && (fadeStart !== undefined
            || map.getAnimations().some((animation) => animation.playState === 'running')))) {
            scheduleFrame();
        }
    }

    function draw(now) {
        const bounds = image.getBoundingClientRect();
        const pixelRatio = window.devicePixelRatio;
        const width = Math.round(bounds.width * pixelRatio);
        const height = Math.round(bounds.height * pixelRatio);
        if (!width || !height) return;
        if (canvas.width !== width) canvas.width = width;
        if (canvas.height !== height) canvas.height = height;
        context.setTransform(width / bounds.width, 0, 0, height / bounds.height, 0, 0);
        context.clearRect(0, 0, bounds.width, bounds.height);
        highlighted = false;
        if (!pointer) return;

        const cardBounds = card.getBoundingClientRect();
        if (pointer.x >= cardBounds.left && pointer.x <= cardBounds.right
            && pointer.y >= cardBounds.top && pointer.y <= cardBounds.bottom) {
            pointer = undefined;
            return;
        }

        const fade = fadeStart === undefined ? 1 : 1 - Math.min(1, Math.max(0, (now - fadeStart) / 200));
        if (!fade) {
            pointer = undefined;
            return;
        }

        const radius = 90;
        const scaleX = bounds.width / 468;
        const scaleY = bounds.height / 176;
        const pointerX = pointer.x - bounds.left;
        const pointerY = pointer.y - bounds.top;
        context.fillStyle = '#fdd000';
        highlighted = true;

        for (const dot of dots) {
            const x = dot.x * scaleX;
            const y = dot.y * scaleY;
            const dx = x - pointerX;
            const dy = y - pointerY;
            const distanceSquared = dx * dx + dy * dy;
            if (distanceSquared >= radius * radius) continue;

            const { scale, alpha } = spotlight(Math.sqrt(distanceSquared), radius);
            context.globalAlpha = fade * (alpha - BASE_ALPHA) / (1 - BASE_ALPHA);
            context.beginPath();
            context.arc(x, y, 1.1 * scaleX * (1 + fade * (scale - 1)), 0, 2 * Math.PI);
            context.fill();
        }
    }

    function fadeOut() {
        clearTimeout(idleTimer);
        if (!pointer || fadeStart !== undefined) return;
        fadeStart = performance.now();
        scheduleFrame();
    }

    function fitMap() {
        const cardBounds = card.getBoundingClientRect();
        const backdropBounds = backdrop.getBoundingClientRect();
        const pinX = backdropBounds.left + map.offsetLeft + office.offsetLeft;
        const pinY = backdropBounds.top + map.offsetTop + office.offsetTop;
        const room = currentParallaxModes().pointer ? MAP_SHIFT : 0;
        const halfWidth = marker.offsetWidth / 2 + room;
        const halfHeight = marker.offsetHeight / 2 + room;
        const overlaps = pinX + halfWidth > cardBounds.left && pinX - halfWidth < cardBounds.right
            && pinY - halfHeight < cardBounds.bottom + 4 && pinY + halfHeight > cardBounds.top;

        // Use layout coordinates so an in-flight transform cannot change the pin clearance.
        map.style.setProperty('--auth-map-offset', `${overlaps ? cardBounds.bottom + 4 - pinY + halfHeight : 0}px`);
        if (canvas.isConnected && pointer) scheduleFrame();
    }

    async function updateMotion() {
        fitMap();
        if (motion.matches) {
            canvas.remove();
            if (frame !== undefined) cancelAnimationFrame(frame);
            clearTimeout(idleTimer);
            frame = pointer = undefined;
            highlighted = false;
            current = target = CENTER;
            pageStyle.removeProperty('--auth-parallax-x');
            pageStyle.removeProperty('--auth-parallax-y');
            return;
        }

        context ??= canvas.getContext('2d');
        if (!context) return;
        dotsRequest ??= fetch(image.src)
            .then((response) => response.ok ? response.text() : '')
            .then(parseDots)
            .catch(() => []);
        dots = await dotsRequest;

        if (dots.length && !motion.matches) {
            image.after(canvas);
        }
    }

    document.addEventListener('pointermove', (event) => {
        if (!currentParallaxModes().pointer || !event.isPrimary || event.pointerType === 'touch') return;
        moveTo(parallaxOffset({
            x: event.clientX / document.documentElement.clientWidth,
            y: event.clientY / window.innerHeight,
        }, MAP_SHIFT));
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', (event) => {
        if (event.pointerType !== 'touch') moveTo(CENTER);
    });
    window.addEventListener('blur', () => moveTo(CENTER));
    window.addEventListener('deviceorientation', (event) => {
        if (!currentParallaxModes().orientation || !coarsePointer.matches) return;
        moveTo(parallaxOffset(orientationToPointer(event), MAP_SHIFT));
    });

    backdrop.addEventListener('pointermove', (event) => {
        if (!canvas.isConnected || !event.isPrimary) return;
        pointer = { x: event.clientX, y: event.clientY };
        fadeStart = undefined;
        clearTimeout(idleTimer);
        idleTimer = setTimeout(fadeOut, 1500);
        scheduleFrame();
    }, { passive: true });
    backdrop.addEventListener('pointerleave', (event) => {
        if (card.contains(event.relatedTarget)) {
            clearTimeout(idleTimer);
            pointer = undefined;
            if (canvas.isConnected && highlighted) scheduleFrame();
        } else {
            fadeOut();
        }
    });
    backdrop.addEventListener('pointercancel', fadeOut);
    backdrop.addEventListener('pointerup', (event) => {
        if (event.pointerType === 'touch') fadeOut();
    });

    const resizeObserver = new ResizeObserver(fitMap);
    resizeObserver.observe(backdrop);
    resizeObserver.observe(card);
    window.addEventListener('resize', fitMap);
    motion.addEventListener('change', updateMotion);
    updateMotion();
}

if (typeof document !== 'undefined') {
    const backdrop = document.querySelector('.auth-backdrop');
    if (backdrop) {
        const map = backdrop.querySelector('.auth-map');
        const office = map.querySelector('.auth-map-office');
        bindOfficeLabel(office);
        const card = document.getElementById('isi');
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        bindOfficeLabel(office);
        bindIntro(card, motion);
        bindMapEffects(backdrop, map, office, card);
        bindParticles(backdrop.querySelector('.auth-lights'), motion);
    }
}

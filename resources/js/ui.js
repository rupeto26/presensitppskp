import { NAV_FROM_KEY, navDirection, PROGRESS_DELAY_MS, shouldShowProgress } from './nav-motion.js';

export const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

export function busyButton(button) {
    const label = [...button.childNodes];
    const accessibleLabel = button.getAttribute('aria-label');
    const spinner = document.createElement('span');
    spinner.className = 'submit-spinner';
    spinner.setAttribute('aria-hidden', 'true');
    button.replaceChildren(spinner, button.dataset.loadingText);
    if (accessibleLabel !== null) button.setAttribute('aria-label', button.dataset.loadingText);
    button.disabled = true;
    return () => {
        button.replaceChildren(...label);
        if (accessibleLabel !== null) button.setAttribute('aria-label', accessibleLabel);
        button.disabled = false;
    };
}

export function initUi() {
    initNavigation();

    const pending = new Map();
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.method === 'dialog') return;
        if (pending.has(form)) {
            event.preventDefault();
            return;
        }
        const button = event.submitter;
        if (!button?.dataset.loadingText) return;

        // Let the browser read the submitter's native form attributes first.
        const start = setTimeout(() => {
            const restore = busyButton(button);
            pending.set(form, restore);
            if (button.hasAttribute('data-download')) setTimeout(() => release(form), 3000);
        }, 0);
        pending.set(form, () => clearTimeout(start));
    });

    function release(form) {
        pending.get(form)?.();
        pending.delete(form);
    }

    window.addEventListener('pageshow', () => {
        for (const form of pending.keys()) release(form);
    });

    const flash = document.querySelector('[data-flash]');
    if (flash) initFlash(flash);

    const filter = document.querySelector('[data-filter-toggle]');
    if (filter) initFilters(filter);
}

function initNavigation() {
    const menu = document.querySelector('nav[aria-label="Menu utama"]');
    const links = [...(menu?.querySelectorAll('a[href]') ?? [])];
    const activeIndex = links.findIndex(link => link.matches('[aria-current="page"]'));
    const index = activeIndex === -1 ? null : activeIndex;
    const progress = document.querySelector('.nav-progress');
    let menuDestination;
    let progressTimer;

    function startProgress() {
        clearTimeout(progressTimer);
        progressTimer = setTimeout(() => progress.classList.add('is-loading'), PROGRESS_DELAY_MS);
    }

    function resetProgress() {
        clearTimeout(progressTimer);
        progress.classList.remove('is-loading');
    }

    window.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || !shouldShowProgress(event, {
            href: link.href,
            origin: link.origin,
            pageOrigin: location.origin,
            download: link.matches('[download], [data-download]'),
            targetBlank: Boolean(link.target && link.target.toLowerCase() !== '_self'),
        })) return;
        if (link.href.includes('#') && link.href.split('#')[0] === location.href.split('#')[0]) return;
        startProgress();
        if (index === null || !links.includes(link)) return;

        try {
            sessionStorage.setItem(NAV_FROM_KEY, String(index));
            menuDestination = link.href;
        } catch {
            // Blocked storage leaves the default fade in place.
        }
    });

    window.addEventListener('submit', event => {
        const form = event.target;
        const submitter = event.submitter;
        if (event.defaultPrevented || submitter?.hasAttribute('data-download')) return;
        const method = submitter?.getAttribute('formmethod')?.toLowerCase() ?? form.method;
        const target = submitter?.getAttribute('formtarget') ?? form.target;
        if (method === 'dialog' || (target && target.toLowerCase() !== '_self')) return;
        startProgress();
    });

    window.addEventListener('pageshow', resetProgress);
    window.addEventListener('pagehide', resetProgress);

    window.addEventListener('pageswap', event => {
        const activation = event.activation;
        if (!menuDestination || activation?.entry?.url !== menuDestination || activation.navigationType === 'traverse') {
            takeMenuIndex();
        }
        menuDestination = undefined;
    });

    window.addEventListener('pagereveal', event => {
        const from = takeMenuIndex();
        if (!event.viewTransition?.types || window.navigation?.activation?.navigationType === 'traverse') return;
        const direction = navDirection(from, index);
        if (direction !== 'fade') event.viewTransition.types.add(direction);
    });
}

function takeMenuIndex() {
    try {
        const value = sessionStorage.getItem(NAV_FROM_KEY);
        sessionStorage.removeItem(NAV_FROM_KEY);
        return value === null ? null : Number(value);
    } catch {
        return null;
    }
}

function initFlash(flash) {
    const close = flash.querySelector('[data-dismiss-flash]');
    let timer;
    const dismiss = () => {
        clearTimeout(timer);
        if (flash.contains(document.activeElement)) document.querySelector('main').focus();
        flash.hidden = true;
    };
    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!flash.matches(':hover, :focus-within')) dismiss();
        }, 5000);
    };
    close.hidden = false;
    close.addEventListener('click', dismiss);
    flash.addEventListener('pointerleave', schedule);
    flash.addEventListener('focusout', schedule);
    schedule();
}

function initFilters(button) {
    const form = button.form;
    const panel = document.getElementById(button.getAttribute('aria-controls'));
    const count = button.querySelector('[data-filter-count]');
    const setOpen = open => button.setAttribute('aria-expanded', String(open));
    button.hidden = false;
    button.addEventListener('click', () => setOpen(button.getAttribute('aria-expanded') === 'false'));
    panel.addEventListener('invalid', () => setOpen(true), true);
    form.addEventListener('change', () => {
        const active = panel.querySelectorAll('select, input[type="checkbox"]');
        count.textContent = 1 + [...active].filter(field => field.type === 'checkbox' ? field.checked : field.value !== '').length;
    });
    panel.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || !button.getClientRects().length) return;
        setOpen(false);
        button.focus();
    });
}

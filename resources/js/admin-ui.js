import { reducedMotion } from './ui.js';

export function initAdminUi() {
    for (const drawer of document.querySelectorAll('.drawer')) {
        const trigger = document.querySelector(`[data-drawer-open="${drawer.id}"]`);
        const open = () => {
            const firstField = drawer.querySelector(':is(input:not([type="hidden"]), select, textarea):not([hidden] *)');
            firstField?.setAttribute('autofocus', '');
            drawer.showModal();
        };
        const close = () => {
            drawer.close();
            trigger.focus({ preventScroll: true });
        };
        let backdropPressed = false;
        trigger.addEventListener('click', open);
        drawer.addEventListener('cancel', event => {
            event.preventDefault();
            close();
        });
        drawer.addEventListener('pointerdown', event => {
            backdropPressed = event.target === drawer;
        });
        drawer.addEventListener('click', event => {
            if ((event.target === drawer && backdropPressed) || event.target.closest('[data-drawer-close]')) close();
        });
    }

    const autoopen = document.querySelector('.drawer[data-drawer-autoopen]');
    if (autoopen) document.querySelector(`[data-drawer-open="${autoopen.id}"]`).click();

    for (const button of document.querySelectorAll('[data-wfh-edit]')) {
        button.addEventListener('click', () => {
            const drawer = button.closest('dialog');
            const forms = drawer.querySelectorAll('[data-wfh-form]');
            const selected = [...forms].find(form => form.dataset.wfhForm === button.dataset.wfhEdit);
            for (const form of forms) {
                form.hidden = form !== selected;
            }
            for (const footer of drawer.querySelectorAll('[data-wfh-footer]')) {
                footer.hidden = footer.dataset.wfhFooter !== selected?.dataset.wfhForm;
            }
            const limit = drawer.querySelector('[data-wfh-limit]');
            if (limit) limit.hidden = Boolean(selected);
            if (selected) {
                selected.dispatchEvent(new Event('wfh-form-shown'));
                selected.elements.name.focus();
            } else {
                drawer.querySelector('[data-wfh-edit]')?.focus();
            }
        });
    }

    for (const form of document.querySelectorAll('[data-wfh-form]')) {
        for (const [field, attribute] of [[form.elements.name, 'data-wfh-name'], [form.elements.radius_m, 'data-wfh-radius']]) {
            const chips = form.querySelectorAll(`[${attribute}]`);
            const update = () => {
                for (const chip of chips) {
                    const preset = chip.getAttribute(attribute);
                    const pressed = attribute === 'data-wfh-radius' ? Number(field.value) === Number(preset) : field.value === preset;
                    chip.setAttribute('aria-pressed', String(pressed));
                }
            };
            field.addEventListener('input', update);
            for (const chip of chips) {
                chip.addEventListener('click', () => {
                    field.value = chip.getAttribute(attribute);
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                });
            }
        }
    }

    const positionPopover = popover => {
        const trigger = document.querySelector(`[popovertarget="${popover.id}"]`);
        const anchor = trigger.getBoundingClientRect();
        const width = document.documentElement.clientWidth;
        const height = document.documentElement.clientHeight;
        const menuWidth = popover.offsetWidth || Math.min(200, width - 16);
        popover.style.left = `${Math.max(8, Math.min(anchor.right, width - 8) - menuWidth)}px`;
        const below = anchor.bottom + 4;
        popover.style.top = `${below + popover.offsetHeight <= height - 8 ? below : Math.max(8, anchor.top - popover.offsetHeight - 4)}px`;
    };
    const popovers = document.querySelectorAll('.admin-popover');
    for (const popover of popovers) {
        popover.addEventListener('beforetoggle', event => {
            if (event.newState === 'open') positionPopover(popover);
        });
        popover.addEventListener('toggle', event => {
            if (event.newState === 'open') positionPopover(popover);
        });
    }
    if (popovers.length) {
        const reposition = () => {
            const popover = document.querySelector('.admin-popover:popover-open');
            if (popover) positionPopover(popover);
        };
        window.addEventListener('resize', reposition);
        window.addEventListener('scroll', reposition, { capture: true, passive: true });
    }

    const row = document.querySelector('[data-row-id][data-row-highlight]');
    if (row) {
        row.classList.add('is-highlighted');
        const bounds = row.getBoundingClientRect();
        const topbar = document.querySelector('.topbar');
        if (bounds.top < (topbar?.getBoundingClientRect().bottom ?? 0) || bounds.bottom > window.innerHeight) {
            row.scrollIntoView({ block: 'center', behavior: reducedMotion.matches ? 'instant' : 'smooth' });
        }
    }
}

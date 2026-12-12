import {
    WEEKDAYS, dayLabel, inclusiveDays, monthGrid, monthLabel, monthStart,
    orderedRange, presets, rangeCalendar, rangeLabel, shiftDays, shiftMonth, weekday, withinRangeLimit,
} from './date-range.js';

const initialized = new WeakSet();
const summary = range => `${rangeLabel(...range)} · ${inclusiveDays(...range)} hari`;
const sameRange = (first, second) => first[0] === second[0] && first[1] === second[1];

export function initPeriodPicker(form) {
    const panel = document.querySelector('#period-panel');
    if (initialized.has(form) || !panel?.showPopover || !panel.showModal) return;
    initialized.add(form);

    const trigger = form.querySelector('.period-trigger');
    const fallback = form.querySelector('.period-fallback');
    const fields = [form.elements.start_date, form.elements.end_date];
    const applied = fields.map(field => field.defaultValue);
    const today = form.dataset.today;
    const results = document.querySelector('.report-results');
    const calendar = panel.querySelector('.period-months');
    const body = panel.querySelector('.period-body');
    const preview = panel.querySelector('.period-preview');
    const announcement = panel.querySelector('.period-announcement');
    const apply = panel.querySelector('[data-period-apply]');
    const presetGroup = panel.querySelector('.period-presets');
    const mobile = matchMedia('(width < 768px)');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const ease = getComputedStyle(panel).getPropertyValue('--enter').trim();
    const choices = presets(today).map(({ label, range }) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        presetGroup.append(button);
        button.addEventListener('click', () => {
            draft = range;
            anchor = hover = null;
            ({ month: visibleMonth, cursor } = rangeCalendar(draft, monthCount));
            body.scrollTop = 0;
            render();
            updateRange(true);
            position();
        });
        return { button, range };
    });
    let mode;
    let draft = applied;
    let anchor;
    let hover;
    let cursor;
    let visibleMonth;
    let monthCount;
    let submitting = false;
    let dates = new Map();
    let weeks = [];

    function position() {
        if (mode !== 'desktop') return;
        const margin = 8;
        const { clientWidth: width, clientHeight: height } = document.documentElement;
        const rect = trigger.getBoundingClientRect();
        if (rect.bottom < 0 || rect.top >= height) {
            close(false);
            return;
        }
        const panelWidth = panel.offsetWidth;
        const left = Math.max(margin, Math.min(rect.left, width - panelWidth - margin));
        const below = height - rect.bottom - margin * 2;
        const above = rect.top - margin * 2;
        const naturalHeight = panel.offsetHeight - body.clientHeight + body.scrollHeight;
        const flip = below < naturalHeight && above > below;
        panel.style.left = `${left}px`;
        panel.style.maxHeight = `${flip ? above : below}px`;
        panel.style.top = `${flip ? rect.top - panel.offsetHeight - margin : rect.bottom + margin}px`;
        panel.style.transformOrigin = `${Math.max(0, Math.min(panelWidth, rect.left + rect.width / 2 - left))}px ${flip ? 'bottom' : 'top'}`;
        panel.toggleAttribute('data-above', flip);
    }

    function updateRange(animate = false, announce = true) {
        const range = anchor && hover && withinRangeLimit(anchor, hover) ? orderedRange(anchor, hover) : draft;
        const [start, end] = range;
        const backwards = anchor === end && start !== end;
        const message = summary(range);
        preview.textContent = message;
        const spoken = anchor && !hover ? `${message}. Pilih tanggal akhir` : message;
        if (announce && announcement.textContent !== spoken) announcement.textContent = spoken;
        for (const { button, range: choice } of choices) {
            button.setAttribute('aria-pressed', String(!anchor && sameRange(choice, range)));
        }
        for (const [date, cell] of dates) {
            const selected = date >= start && date <= end;
            const endpoint = date === start || date === end;
            const unavailable = Boolean(anchor && !withinRangeLimit(anchor, date));
            cell.setAttribute('aria-selected', String(selected));
            cell.toggleAttribute('data-endpoint', endpoint);
            const button = cell.firstElementChild;
            if (unavailable) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
            if (animate && endpoint && !reducedMotion.matches) {
                button.firstElementChild.animate([{ transform: 'scale(.8)' }, { transform: 'scale(1)' }], {
                    duration: 140, easing: ease,
                });
            }
        }
        for (const { week, band, rowDates } of weeks) {
            const first = rowDates.findIndex(date => date >= start && date <= end);
            if (first < 0) {
                band.hidden = true;
                delete band.dataset.segment;
                continue;
            }
            const last = rowDates.findLastIndex(date => date >= start && date <= end);
            const left = first + (rowDates[first] === start ? .5 : 0);
            const right = last + (rowDates[last] === end ? .5 : 1);
            const span = Math.max(0, right - left);
            const key = `${left}/${span}/${backwards}`;
            if (band.dataset.segment === key) continue;
            band.dataset.segment = key;
            band.hidden = span === 0;
            if (band.hidden) continue;
            week.style.setProperty('--band-left', `${left / 7 * 100}%`);
            week.style.setProperty('--band-width', `${span / 7 * 100}%`);
            band.style.transformOrigin = backwards ? 'right' : 'left';
            if (animate && !reducedMotion.matches) {
                for (const running of band.getAnimations()) running.cancel();
                band.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 160, easing: ease });
            }
        }
    }

    function render(direction = 0) {
        dates = new Map();
        weeks = [];
        const months = [];
        for (let index = 0; index < monthCount; index++) {
            const month = shiftMonth(visibleMonth, index);
            if (index && month === visibleMonth) break;
            const section = document.createElement('div');
            section.className = 'period-month';
            const heading = document.createElement('h3');
            heading.textContent = monthLabel(month);
            const grid = document.createElement('div');
            grid.setAttribute('role', 'grid');
            grid.setAttribute('aria-label', heading.textContent);
            grid.setAttribute('aria-multiselectable', 'true');
            const headers = document.createElement('div');
            headers.className = 'period-weekdays';
            headers.setAttribute('role', 'row');
            for (const day of WEEKDAYS) {
                const label = document.createElement('span');
                label.setAttribute('role', 'columnheader');
                label.setAttribute('aria-label', day);
                label.textContent = day.slice(0, 3);
                headers.append(label);
            }
            grid.append(headers);
            for (const rowDates of monthGrid(month)) {
                const week = document.createElement('div');
                week.className = 'period-week';
                week.setAttribute('role', 'row');
                const band = document.createElement('span');
                band.className = 'period-band';
                band.setAttribute('aria-hidden', 'true');
                band.hidden = true;
                week.append(band);
                for (const date of rowDates) {
                    const cell = document.createElement('div');
                    cell.setAttribute('role', 'gridcell');
                    week.append(cell);
                    if (!date) {
                        cell.setAttribute('aria-hidden', 'true');
                        continue;
                    }
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.tabIndex = date === cursor ? 0 : -1;
                    button.dataset.date = date;
                    button.setAttribute('aria-label', dayLabel(date));
                    if (date === today) button.setAttribute('aria-current', 'date');
                    const number = document.createElement('span');
                    number.textContent = Number(date.slice(-2));
                    button.append(number);
                    cell.append(button);
                    dates.set(date, cell);
                }
                grid.append(week);
                weeks.push({ week, band, rowDates });
            }
            section.append(heading, grid);
            months.push(section);
        }
        calendar.replaceChildren(...months);
        updateRange(false, false);
        if (direction && !reducedMotion.matches) {
            for (const running of calendar.getAnimations()) running.cancel();
            calendar.animate([{ transform: `translateX(${direction * 24}px)`, opacity: 0 }, {
                transform: 'translateX(0)', opacity: 1,
            }], { duration: 200, easing: ease });
        }
    }

    function focusDay(date) {
        dates.get(cursor)?.firstElementChild.setAttribute('tabindex', '-1');
        cursor = date;
        if (!dates.has(date)) {
            const direction = date < visibleMonth ? -1 : 1;
            visibleMonth = direction < 0 ? monthStart(date) : shiftMonth(monthStart(date), 1 - monthCount);
            render(direction);
            position();
        }
        const button = dates.get(date)?.firstElementChild;
        if (!button || !mode) return;
        button.tabIndex = 0;
        button.focus();
    }

    function open() {
        if (submitting) return;
        draft = applied;
        anchor = hover = null;
        mode = mobile.matches ? 'mobile' : 'desktop';
        monthCount = mode === 'desktop' && form.clientWidth >= 800 ? 2 : 1;
        ({ month: visibleMonth, cursor } = rangeCalendar(draft, monthCount, today));
        panel.toggleAttribute('data-wide', monthCount === 2);
        panel.dataset.mode = mode;
        panel.style.cssText = '';
        render();
        panel.inert = false;
        trigger.setAttribute('aria-expanded', 'true');
        if (mode === 'mobile') {
            panel.removeAttribute('popover');
            panel.showModal();
        } else {
            panel.setAttribute('popover', 'manual');
            panel.showPopover();
            position();
        }
        body.scrollTop = 0;
        if (mode) focusDay(cursor);
        if (mode) updateRange();
    }

    function close(restoreFocus = true) {
        if (!mode) return;
        const wasMobile = mode === 'mobile';
        mode = undefined;
        trigger.setAttribute('aria-expanded', 'false');
        if (wasMobile) panel.close();
        else panel.hidePopover();
        panel.inert = true;
        if (restoreFocus) trigger.focus({ preventScroll: true });
    }

    function previewEnd(date) {
        if (!anchor || submitting) return;
        const next = date && withinRangeLimit(anchor, date) ? date : null;
        if (next === hover) return;
        hover = next;
        updateRange(true);
    }

    trigger.addEventListener('click', () => mode ? close() : open());
    panel.querySelector('[data-period-cancel]').addEventListener('click', () => close());
    panel.addEventListener('cancel', event => {
        event.preventDefault();
        close();
    });
    document.addEventListener('keydown', event => {
        if (mode && !submitting && event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    }, true);
    document.addEventListener('pointerdown', event => {
        if (!mode || submitting || trigger.contains(event.target)) return;
        if (mode === 'desktop' && !panel.contains(event.target)) close();
    });
    panel.addEventListener('click', event => {
        if (submitting) return;
        if (mode === 'mobile' && event.target === panel) {
            const rect = panel.getBoundingClientRect();
            if (event.clientY < rect.top) close();
            return;
        }
        const step = event.target.closest('[data-month-step]');
        if (step) {
            const direction = Number(step.dataset.monthStep);
            visibleMonth = shiftMonth(visibleMonth, direction);
            cursor = shiftMonth(cursor, direction);
            hover = null;
            render(direction);
            position();
            announcement.textContent = monthLabel(visibleMonth);
            return;
        }
        const date = event.target.closest('[data-date]')?.dataset.date;
        if (!date || (anchor && !withinRangeLimit(anchor, date))) return;
        dates.get(cursor)?.firstElementChild.setAttribute('tabindex', '-1');
        cursor = date;
        dates.get(date).firstElementChild.tabIndex = 0;
        draft = anchor ? orderedRange(anchor, date) : [date, date];
        anchor = anchor ? null : date;
        hover = null;
        updateRange(true);
    });
    calendar.addEventListener('pointerover', event => {
        if (event.pointerType !== 'touch') previewEnd(event.target.closest('[data-date]')?.dataset.date);
    });
    calendar.addEventListener('pointerleave', () => previewEnd(null));
    calendar.addEventListener('focusin', event => previewEnd(event.target.dataset.date));
    calendar.addEventListener('focusout', event => {
        if (!calendar.contains(event.relatedTarget)) previewEnd(null);
    });
    calendar.addEventListener('keydown', event => {
        const date = event.target.dataset.date;
        if (!date || submitting) return;
        const dayOffsets = {
            ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7,
            Home: -weekday(date), End: 6 - weekday(date),
        };
        let next;
        if (event.key === 'PageUp' || event.key === 'PageDown') {
            next = shiftMonth(date, (event.key === 'PageUp' ? -1 : 1) * (event.shiftKey ? 12 : 1));
        } else if (Object.hasOwn(dayOffsets, event.key)) {
            next = shiftDays(date, dayOffsets[event.key]);
        }
        if (!next) return;
        event.preventDefault();
        focusDay(next);
    });
    form.addEventListener('submit', event => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        if (event.submitter !== apply) return;
        if (!mode || !withinRangeLimit(...draft)) {
            event.preventDefault();
            return;
        }
        fields.forEach((field, index) => { field.value = draft[index]; });
        submitting = true;
        apply.textContent = 'Memuat...';
        apply.setAttribute('aria-disabled', 'true');
        announcement.textContent = 'Memuat rekap';
        results.setAttribute('aria-busy', 'true');
        queueMicrotask(() => {
            if (event.defaultPrevented) resetSubmission();
        });
    });

    function resetSubmission() {
        fields.forEach((field, index) => { field.value = applied[index]; });
        submitting = false;
        apply.textContent = 'Terapkan';
        apply.removeAttribute('aria-disabled');
        results.removeAttribute('aria-busy');
    }

    window.addEventListener('pageshow', () => {
        if (!submitting) return;
        close(false);
        resetSubmission();
    });
    window.addEventListener('scroll', position, { passive: true });
    window.addEventListener('resize', () => {
        if (!mode || submitting) return;
        if ((mode === 'mobile') !== mobile.matches) {
            close();
            return;
        }
        const columns = mode === 'desktop' && form.clientWidth >= 800 ? 2 : 1;
        if (columns !== monthCount) {
            const focused = calendar.contains(document.activeElement);
            const previousCursor = cursor;
            monthCount = columns;
            ({ month: visibleMonth, cursor } = rangeCalendar(draft, monthCount, cursor));
            panel.toggleAttribute('data-wide', columns === 2);
            render();
            if (focused) focusDay(previousCursor);
        }
        position();
    });

    resetSubmission();
    fallback.hidden = true;
    panel.inert = true;
    panel.hidden = trigger.hidden = form.querySelector('#period-label').hidden = false;
}

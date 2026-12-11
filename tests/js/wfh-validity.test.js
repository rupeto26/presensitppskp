import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validityPreset } from '../../resources/js/wfh-validity.js';

test('today, week and open-ended presets', () => {
    assert.deepEqual(validityPreset('today', '2026-12-29'), { from: '2026-12-29', until: '2026-12-29' });
    assert.deepEqual(validityPreset('week', '2026-12-29'), { from: '2026-12-29', until: '2027-01-04' });
    assert.deepEqual(validityPreset('open', '2026-12-29'), { from: '2026-12-29', until: '' });
});

test('one month clamps the next month before subtracting one day', () => {
    assert.deepEqual(validityPreset('month', '2026-01-31'), { from: '2026-01-31', until: '2026-02-27' });
    assert.deepEqual(validityPreset('month', '2028-01-31'), { from: '2028-01-31', until: '2028-02-28' });
    assert.deepEqual(validityPreset('month', '2026-12-31'), { from: '2026-12-31', until: '2027-01-30' });
});

test('chips follow manual changes and open-ended preserves the start date', async () => {
    const from = Object.assign(new EventTarget(), { value: '2026-12-30' });
    const until = Object.assign(new EventTarget(), { value: '' });
    const chips = Object.fromEntries(['today', 'week', 'month', 'open'].map(name => [
        name,
        Object.assign(new EventTarget(), {
            dataset: { wfhPreset: name },
            setAttribute(attribute, value) {
                assert.equal(attribute, 'aria-pressed');
                this.pressed = value;
            },
        }),
    ]));
    const group = {
        dataset: { wfhValidity: '2026-12-29' },
        closest: () => ({ elements: { valid_from: from, valid_until: until } }),
        querySelectorAll: () => Object.values(chips),
    };
    globalThis.document = {
        querySelectorAll: selector => selector === '[data-wfh-validity]' ? [group] : [],
        querySelector: () => null,
    };
    globalThis.matchMedia = () => ({ matches: false });

    const { initAdminUi } = await import('../../resources/js/admin-ui.js');
    initAdminUi();
    assert.equal(chips.open.pressed, 'true');
    until.value = '2026-12-31';
    until.dispatchEvent(new Event('input'));
    assert.equal(chips.open.pressed, 'false');
    chips.open.dispatchEvent(new Event('click'));
    assert.deepEqual([from.value, until.value], ['2026-12-30', '']);

    chips.week.dispatchEvent(new Event('click'));
    assert.deepEqual([from.value, until.value], ['2026-12-29', '2027-01-04']);
    assert.equal(chips.week.pressed, 'true');
    until.value = '2026-12-29';
    until.dispatchEvent(new Event('input'));
    assert.equal(chips.today.pressed, 'true');
    assert.equal(chips.week.pressed, 'false');
});

import assert from 'node:assert/strict';
import test from 'node:test';

test('menutup modal sebelum animasi selesai agar tombol berikutnya dapat menerima klik', async () => {
    const handlers = new Map();
    let modal = true;
    const drawer = {
        id: 'uji',
        classList: new Set(),
        addEventListener: (name, handler) => handlers.set(name, handler),
        getAnimations: () => [{ finished: new Promise(() => {}) }],
        close: () => { modal = false; },
    };
    drawer.classList.contains = drawer.classList.has.bind(drawer.classList);
    drawer.classList.remove = drawer.classList.delete.bind(drawer.classList);
    const trigger = { addEventListener() {}, focus() {} };
    globalThis.matchMedia = () => ({ matches: false });
    globalThis.document = {
        querySelectorAll: selector => selector === '.drawer' ? [drawer] : [],
        querySelector: selector => selector.startsWith('[data-drawer-open') ? trigger : null,
    };
    const { initAdminUi } = await import('../../resources/js/admin-ui.js');
    initAdminUi();
    handlers.get('cancel')({ preventDefault() {} });
    assert.equal(modal, false);
});

test('membuka form ubah WFH di laci yang sama dan memberi tahu peta saat form terlihat', async () => {
    const events = [];
    const form = key => ({
        dataset: { wfhForm: key },
        hidden: key !== 'wfh-1',
        dispatchEvent(event) { events.push([key, event.type, this.hidden]); },
        elements: { name: { focus() { events.push([key, 'focus']); } } },
    });
    const add = form('wfh-1');
    const edit = form('wfh-1-7');
    const drawer = { querySelectorAll: () => [add, edit] };
    const button = key => ({
        dataset: { wfhEdit: key },
        closest: () => drawer,
        addEventListener(name, handler) { this[name] = handler; },
    });
    const editButton = button('wfh-1-7');
    const cancelButton = button('wfh-1');
    globalThis.document = {
        querySelectorAll: selector => selector === '[data-wfh-edit]' ? [editButton, cancelButton] : [],
        querySelector: () => null,
    };
    const { initAdminUi } = await import('../../resources/js/admin-ui.js');
    initAdminUi();

    editButton.click();
    assert.equal(add.hidden, true);
    assert.equal(edit.hidden, false);
    cancelButton.click();
    assert.equal(add.hidden, false);
    assert.equal(edit.hidden, true);
    assert.deepEqual(events, [
        ['wfh-1-7', 'wfh-form-shown', false], ['wfh-1-7', 'focus'],
        ['wfh-1', 'wfh-form-shown', false], ['wfh-1', 'focus'],
    ]);
});

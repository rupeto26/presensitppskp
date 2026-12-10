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

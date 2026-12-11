import assert from 'node:assert/strict';
import test from 'node:test';
import {
    geoToMap, introPlan, orientationToPointer, parallaxModes, parallaxOffset, parseDots, particleCount, spotlight,
} from '../../resources/js/login-map.js';

test('inisialisasi memasang satu handler per aksi pada pin kantor', async t => {
    const clicks = [];
    const label = { hidden: true };
    const button = {
        addEventListener: (event, callback) => { if (event === 'click') clicks.push(callback); },
        setAttribute() {}, offsetWidth: 20, offsetHeight: 20,
    };
    const bounds = { top: 0, left: 0, bottom: 100, right: 100 };
    const office = {
        querySelector: selector => selector === 'button' ? button : label,
        addEventListener() {}, offsetLeft: 0, offsetTop: 0,
    };
    const map = {
        querySelector: selector => selector === 'img' ? {} : office,
        offsetLeft: 0, offsetTop: 0, style: { setProperty() {} },
    };
    const card = { dataset: { intro: 'off' }, getBoundingClientRect: () => bounds };
    const backdrop = {
        querySelector: () => map, getBoundingClientRect: () => bounds, addEventListener() {},
        parentElement: { style: { removeProperty() {} } },
    };
    const globals = {
        document: {
            querySelector: () => backdrop, getElementById: () => card, addEventListener() {},
            createElement: () => ({ setAttribute() {}, remove() {}, getContext: () => null }),
            documentElement: { addEventListener() {} },
        },
        window: { matchMedia: () => ({ matches: true, addEventListener() {} }), addEventListener() {} },
        ResizeObserver: class { observe() {} },
    };
    Object.assign(globalThis, globals);
    t.after(() => { for (const name of Object.keys(globals)) delete globalThis[name]; });

    await import('../../resources/js/login-map.js?initialization');

    assert.equal(clicks.length, 1);
    clicks[0]();
    assert.equal(label.hidden, false);
    clicks[0]();
    assert.equal(label.hidden, true);
});

test('rencana intro hanya membuka splash login sekali per sesi tab', () => {
    const normal = { reducedMotion: false, hasErrors: false, splashSeen: false, isPasswordPage: false };

    for (const [state, expected] of [
        [{}, { splash: true, bloom: true }],
        [{ splashSeen: true }, { splash: false, bloom: true }],
        [{ hasErrors: true }, { splash: false, bloom: false }],
        [{ reducedMotion: true }, { splash: false, bloom: false }],
        [{ isPasswordPage: true }, { splash: false, bloom: true }],
    ]) {
        assert.deepEqual(introPlan({ ...normal, ...state }), expected);
    }
});

test('jumlah partikel mengikuti breakpoint 640 piksel', () => {
    assert.equal(particleCount(320), 12);
    assert.equal(particleCount(639), 12);
    assert.equal(particleCount(640), 24);
    assert.equal(particleCount(1280), 24);
});

test('koordinat kantor diproyeksikan ke viewBox peta', () => {
    const { x, y } = geoToMap(-6.2380, 106.7988);
    assert.ok(Math.abs(x - 122.0) < 0.05);
    assert.ok(Math.abs(y - 126.4) < 0.05);
});

test('koordinat lingkaran SVG dibaca sebagai angka', () => {
    const svg = '<svg><circle cx="1.5" cy="2" r="1"/><circle cx="3" cy="4.5" r="1"/></svg>';
    assert.deepEqual(parseDots(svg), [{ x: 1.5, y: 2 }, { x: 3, y: 4.5 }]);
});

test('skala dan opasitas sorotan meluruh hingga nilai dasar di batas radius', () => {
    const center = spotlight(0, 90);
    const middle = spotlight(45, 90);
    const edge = spotlight(90, 90);

    assert.deepEqual(center, { scale: 2, alpha: 1 });
    assert.equal(edge.scale, 1);
    assert.deepEqual(spotlight(200, 90), edge);
    assert.ok(middle.scale > edge.scale && middle.scale < center.scale);
    assert.ok(middle.alpha > edge.alpha && middle.alpha < center.alpha);
});

test('reduced motion menonaktifkan kedua mode parallax', () => {
    for (const needsOrientationPermission of [true, false]) {
        assert.deepEqual(parallaxModes({ reducedMotion: true, needsOrientationPermission }), {
            pointer: false, orientation: false,
        });
    }
});

test('izin orientasi hanya menonaktifkan parallax orientasi', () => {
    assert.deepEqual(parallaxModes({ reducedMotion: false, needsOrientationPermission: true }), {
        pointer: true, orientation: false,
    });
});

test('kedua mode parallax aktif jika orientasi tidak memerlukan izin', () => {
    assert.deepEqual(parallaxModes({ reducedMotion: false, needsOrientationPermission: false }), {
        pointer: true, orientation: true,
    });
});

test('parallax berlawanan arah dari pusat dan dibatasi pada jarak maksimum', () => {
    assert.deepEqual(parallaxOffset({ x: 0.5, y: 0.5 }, 16), { x: 0, y: 0 });
    assert.deepEqual(parallaxOffset({ x: 1, y: 0 }, 16), { x: -16, y: 16 });
    assert.deepEqual(parallaxOffset({ x: -0.25, y: 1.5 }, 6), { x: 6, y: -6 });
});

test('orientasi dibatasi pada 20 derajat di sekitar posisi netral', () => {
    assert.deepEqual(orientationToPointer({ gamma: 20, beta: 45 }), { x: 1, y: 0.5 });
    assert.deepEqual(orientationToPointer({ gamma: -30, beta: 80 }), { x: 0, y: 1 });
    assert.deepEqual(orientationToPointer({ gamma: 0, beta: 25 }), { x: 0.5, y: 0 });
    assert.deepEqual(orientationToPointer({ gamma: null, beta: null }), { x: 0.5, y: 0.5 });
});

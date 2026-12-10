import assert from 'node:assert/strict';
import test from 'node:test';
import { NAV_FROM_KEY, navDirection, PROGRESS_DELAY_MS, shouldShowProgress } from '../../resources/js/nav-motion.js';

test('arah geser mengikuti urutan menu', () => {
    assert.equal(navDirection(1, 3), 'slide-down');
    assert.equal(navDirection(3, 1), 'slide-up');
    assert.equal(navDirection(2, 2), 'fade');
    assert.equal(navDirection(null, 2), 'fade');
    assert.equal(navDirection(2, null), 'fade');
});

test('bilah progres mengikuti klik kiri biasa ke halaman pada origin yang sama', () => {
    const click = { button: 0, ctrlKey: false, metaKey: false, shiftKey: false, altKey: false, defaultPrevented: false };
    const link = {
        href: 'https://presensi.test/rekap', origin: 'https://presensi.test', pageOrigin: 'https://presensi.test',
        download: false, targetBlank: false, isDownloadSubmit: false,
    };

    assert.equal(shouldShowProgress(click, link), true);
    for (const key of ['ctrlKey', 'metaKey', 'shiftKey', 'altKey', 'defaultPrevented']) {
        assert.equal(shouldShowProgress({ ...click, [key]: true }, link), false, key);
    }
    assert.equal(shouldShowProgress({ ...click, button: 1 }, link), false);
    assert.equal(shouldShowProgress(click, { ...link, origin: 'https://other.test' }), false);
    for (const key of ['download', 'targetBlank', 'isDownloadSubmit']) {
        assert.equal(shouldShowProgress(click, { ...link, [key]: true }), false, key);
    }
});

test('kunci penyimpanan dan ambang tunggu navigasi', () => {
    assert.equal(NAV_FROM_KEY, 'nav-from');
    assert.equal(PROGRESS_DELAY_MS, 200);
});

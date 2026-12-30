import assert from 'node:assert/strict';
import test from 'node:test';
import { assessLocation, cameraStep, distanceSummary, formatDistance, gpsAccuracyLimit, resultSummary } from '../../resources/js/attendance-steps.js';

const ready = { modelReady: true, phase: null, error: false, saved: false };

test('the chip is hidden during loading, errors, and after saving', () => {
    assert.equal(cameraStep({ ...ready, modelReady: false }), null);
    assert.equal(cameraStep({ ...ready, phase: 'turn', error: true }), null);
    assert.equal(cameraStep({ ...ready, phase: 'verified', saved: true }), null);
});

test('the chip follows camera instructions', () => {
    assert.equal(cameraStep(ready), 1);
    assert.equal(cameraStep({ ...ready, phase: 'recalibrate' }), 1);
    assert.equal(cameraStep({ ...ready, phase: 'turn' }), 2);
    assert.equal(cameraStep({ ...ready, phase: 'return' }), 3);
    assert.equal(cameraStep({ ...ready, phase: 'verified' }), 3);
});

test('the check-in summary shows the Jakarta time, date, and office', () => {
    const expected = {
        title: 'Presensi masuk tercatat',
        time: '17.30',
        date: 'Kamis, 10 Desember 2026',
        place: 'WFO · Kementerian ATR/BPN',
    };
    for (const at of ['2026-12-10T10:30:53Z', '2026-12-10 17:30:53']) {
        assert.deepEqual(resultSummary({ side: 'in', at, mode: 'WFO', officeName: 'Kementerian ATR/BPN' }), expected);
    }
});

test('the check-out summary shows WFH without an office name', () => {
    const record = { side: 'out', at: '2026-12-10T17:15:00Z', mode: 'WFH' };
    const expected = {
        title: 'Presensi pulang tercatat',
        time: '00.15',
        date: 'Jumat, 11 Desember 2026',
        place: 'WFH',
    };
    assert.deepEqual(resultSummary(record), expected);
    assert.deepEqual(resultSummary({ ...record, officeName: 'Kantor terdekat' }), expected);
    assert.equal(resultSummary({ ...record, wfhName: 'Rumah' }).place, 'WFH · Rumah');
});

test('the distance box follows the confirmed WFH result when radii overlap', () => {
    const office = { name: 'Kantor', radius_m: 100 };
    const wfh = { name: 'Rumah' };
    assert.deepEqual(distanceSummary(office, 47, wfh), { outside: false, label: '47 m dari Kantor' });
    assert.deepEqual(distanceSummary(office, 47, wfh, 'WFH'), { outside: false, label: 'Di lokasi WFH: Rumah' });
    assert.deepEqual(distanceSummary(office, 101, null), { outside: true, label: '101 m dari Kantor, di luar radius' });
});

const office = { name: 'Kantor', latitude: 0, longitude: 0, radius_m: 100, ip_is_office: false, wifi_outage: false };
const home = { name: 'Rumah', latitude: 0, longitude: 0.01, radius_m: 100 };
const gps = (lng, accuracy = 10) => ({ lat: 0, lng, accuracy });

test('only office Wi-Fi inside the nearest office radius uses the higher GPS accuracy limit', () => {
    const knownOffice = { ...office, ip_is_office: true };
    const cases = [
        ['office Wi-Fi', assessLocation(gps(0), [knownOffice], []), 500],
        ['Wi-Fi outage', assessLocation(gps(0), [{ ...office, wifi_outage: true }], []), 150],
        ['WFH inside office radius', assessLocation(gps(0), [office], [{ ...home, longitude: 0 }]), 150],
        ['office IP outside radius', assessLocation(gps(0.01), [knownOffice], [home]), 150],
        ['no office', assessLocation(gps(0.01), [], [home]), 150],
    ];
    for (const [name, assessment, expected] of cases) {
        assert.equal(gpsAccuracyLimit(assessment, 150, 500), expected, name);
    }
    assert.equal(gpsAccuracyLimit(assessLocation(gps(0), [knownOffice], []), 150, 100), 150);
});

test('a sample well outside both radii is blocked with the nearest office distance', () => {
    const result = assessLocation(gps(0.02), [office], [home]);
    assert.equal(result.state, 'outside');
    assert.equal(result.message, 'Anda 2,2 km dari Kantor. Presensi hanya bisa di kantor atau lokasi WFH Anda.');
    assert.equal(result.networkWarning, false);
    assert.match(assessLocation(gps(0.02), [office], []).message, /Presensi hanya bisa di kantor\.$/);
});

test('uncertainty at either edge of the office radius lets the server decide', () => {
    assert.equal(assessLocation(gps(0.001, 80), [office], []).state, 'continue');
    assert.equal(assessLocation(gps(0.0008, 80), [office], []).state, 'continue');
});

test('WFH remains eligible even if office Wi-Fi is absent', () => {
    const result = assessLocation(gps(0.01), [office], [home]);
    assert.equal(result.state, 'continue');
    assert.equal(result.mode, 'WFH');
    assert.equal(result.networkWarning, false);
    assert.equal(assessLocation(gps(0.0008, 10), [office], [{ ...home, longitude: 0.00175 }]).state, 'continue');
});

test('only the nearest office decides the Wi-Fi block and an outage permits continuing', () => {
    const other = { ...office, longitude: 0.0003, ip_is_office: true };
    const blocked = assessLocation(gps(0), [other, office], []);
    assert.equal(blocked.state, 'network');
    assert.equal(blocked.message, 'Sambungkan ke Wi-Fi kantor untuk presensi WFO.');
    assert.equal(assessLocation(gps(0), [other], []).state, 'continue');
    const outage = assessLocation(gps(0), [{ ...office, wifi_outage: true }], []);
    assert.equal(outage.state, 'continue');
    assert.equal(outage.network, 'Wi-Fi kantor sedang gangguan');
});

test('without an active office, WFH may continue and other positions are blocked', () => {
    assert.equal(assessLocation(gps(0.01), [], [home]).state, 'continue');
    for (const locations of [[], [home]]) {
        const result = assessLocation(gps(0), [], locations);
        assert.equal(result.state, 'outside');
        assert.equal(result.message, 'Anda di luar lokasi presensi yang terdaftar.');
    }
});

test('new best samples can unblock and block camera verification again', () => {
    const knownOffice = { ...office, ip_is_office: true };
    const samples = [gps(0.003, 40), gps(0.0001, 18), gps(0.004, 8)];
    assert.deepEqual(samples.map(sample => assessLocation(sample, [knownOffice], []).state), ['outside', 'continue', 'outside']);
});

test('distance uses whole metres and Indonesian kilometre formatting', () => {
    for (const [meters, expected] of [[999, '999 m'], [1000, '1 km'], [1200, '1,2 km'], [27000, '27 km']]) {
        assert.equal(formatDistance(meters), expected);
    }
});

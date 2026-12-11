import assert from 'node:assert/strict';
import test from 'node:test';
import { cameraStep, resultSummary } from '../../resources/js/attendance-steps.js';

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

test('the distance box follows the confirmed WFH result when radii overlap', async () => {
    const { distanceSummary } = await import('../../resources/js/attendance-steps.js');
    const office = { name: 'Kantor', radius_m: 100 };
    const wfh = { name: 'Rumah' };
    assert.deepEqual(distanceSummary(office, 47, wfh), { outside: false, label: '47 m dari Kantor' });
    assert.deepEqual(distanceSummary(office, 47, wfh, 'WFH'), { outside: false, label: 'Di lokasi WFH: Rumah' });
    assert.deepEqual(distanceSummary(office, 101, null), { outside: true, label: '101 m dari Kantor, di luar radius' });
});

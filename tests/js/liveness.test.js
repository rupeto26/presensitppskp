import assert from 'node:assert/strict';
import test from 'node:test';
import { checkTurn, medianYaw, startTurn, turnProgress, yawRatio } from '../../resources/js/liveness.js';

const play = (state, ratios) => ratios.reduce(checkTurn, state);

test('progres toleh memakai jarak absolut dari baseline dan dibatasi antara nol dan satu', () => {
    assert.equal(turnProgress(0.5, 0.5), 0);
    for (const ratio of [0.56, 0.44]) {
        assert.ok(Math.abs(turnProgress(ratio, 0.5) - 0.5) < 1e-10);
    }
    assert.equal(turnProgress(0.625, 0.5), 1);
    assert.equal(turnProgress(0.3, 0.5), 1);
    assert.equal(turnProgress(NaN, 0.5), 0);
    assert.equal(turnProgress(0.5, undefined), 0);
    assert.equal(checkTurn(startTurn(0.5, 'left'), 0.3).phase, 'turn');
});

test('menghitung yaw dari titik hidung 30 dan kedua ujung rahang', () => {
    const positions = Array.from({ length: 68 }, () => ({ x: 0 }));
    positions[0].x = 20;
    positions[16].x = 120;
    positions[30].x = 82;
    assert.equal(yawRatio(positions), 0.62);
});

test('lulus setelah tiga frame menoleh sesuai arah lalu tiga frame menghadap depan', () => {
    for (const [direction, turned] of [['left', 0.62], ['right', 0.38]]) {
        const challenge = startTurn(0.5, direction);
        const partial = play(challenge, [turned, turned, NaN, turned, turned]);
        assert.equal(partial.phase, 'turn');
        const returning = checkTurn(partial, turned);
        assert.equal(returning.phase, 'return');
        const almost = play(returning, [0.45, 0.55, NaN, 0.5, 0.5]);
        assert.equal(almost.phase, 'return');
        assert.equal(checkTurn(almost, 0.5).phase, 'verified');
    }
});

test('lulus setelah mengoreksi arah toleh dan kembali menghadap depan', () => {
    for (const [direction, correct, wrong] of [['left', 0.62, 0.38], ['right', 0.38, 0.62]]) {
        const challenge = startTurn(0.5, direction);
        const corrected = play(challenge, [correct, wrong]);
        assert.equal(corrected.phase, 'turn');
        assert.equal(corrected.direction, direction);
        assert.equal(corrected.wrongDirection, true);
        assert.equal(corrected.consecutive, 0);
        const returning = play(corrected, [correct, correct, correct]);
        assert.equal(returning.wrongDirection, false);
        assert.equal(play(returning, [0.5, 0.5, 0.5]).phase, 'verified');
    }
});

test('meminta ulang jika median kalibrasi di luar rentang depan', () => {
    assert.equal(medianYaw([0.5, 0.7, 0.6, 0.4]), 0.55);
    for (const ratios of [[0.31, 0.32, 0.41], [0.64, 0.68, 0.71]]) {
        assert.equal(startTurn(medianYaw(ratios), 'left').phase, 'recalibrate');
    }
    for (const baseline of [0.35, 0.65]) {
        assert.equal(startTurn(baseline, 'left').phase, 'turn');
    }
});

test('tetap menunggu dalam deret panjang tanpa tolehan', () => {
    let challenge = startTurn(0.5, 'left');
    for (let frame = 0; frame < 10_000; frame++) {
        challenge = checkTurn(challenge, frame % 2 ? 0.49 : 0.51);
        assert.equal(challenge.phase, 'turn');
        assert.equal(challenge.consecutive, 0);
    }
});

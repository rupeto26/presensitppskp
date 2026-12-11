import assert from 'node:assert/strict';
import test from 'node:test';
import { parseCoordinates } from '../../resources/js/coordinates.js';

const jakarta = { lat: -6.2088, lng: 106.8456 };
for (const text of [
    '-6.2088, 106.8456',
    '-6.2088 106.8456',
    '  -6.2088 , +106.8456  ',
    '\t-6.2088\n+106.8456',
    'https://www.google.com/maps/@-6.2088,106.8456,17z',
    'https://maps.google.com/?q=-6.2088,%2B106.8456',
    'https://www.google.co.id/maps?ll=-6.2088%2C+106.8456',
    'https://www.google.com/maps/place/Rumah/data=!3d-6.2088!4d106.8456',
    'https://www.google.com/maps/place/Rumah/@-6.2,106.8,16z/data=!3d-6.2088!4d106.8456!16sRumah',
]) {
    test(`membaca ${JSON.stringify(text)}`, () => {
        assert.deepEqual(parseCoordinates(text), jakarta);
    });
}

test('menerima batas rentang dan koordinat nol', () => {
    assert.deepEqual(parseCoordinates('+90, -180'), { lat: 90, lng: -180 });
    assert.deepEqual(parseCoordinates('0 0'), { lat: 0, lng: 0 });
});

test('menolak teks sampah dan koordinat di luar rentang', () => {
    for (const text of [
        '', null, 'rumah -6.2, 106.8', '-6.2, 106.8, 17', '-6.2,', 'NaN, 106.8',
        '90.1, 106.8', '-91 0', '0 180.1', '0 -181', '0 1e999',
        'https://www.google.com/maps?q=Jakarta', 'https://www.google.com/maps/@-6.2088,181,17z',
        'https://example.org/maps?q=-6.2088,106.8456',
    ]) {
        assert.equal(parseCoordinates(text), null, String(text));
    }
});

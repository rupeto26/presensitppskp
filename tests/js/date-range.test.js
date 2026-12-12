import assert from 'node:assert/strict';
import test from 'node:test';
import {
    WEEKDAYS, dayLabel, inclusiveDays, monthGrid, monthLabel, orderedRange, presets,
    rangeCalendar, rangeLabel, shiftDays, shiftMonth, withinRangeLimit,
} from '../../resources/js/date-range.js';

test('February 2027 fits four Monday-first weeks', () => {
    const grid = monthGrid('2027-02-01');
    assert.equal(grid.length, 4);
    assert.deepEqual(grid[0], ['2027-02-01', '2027-02-02', '2027-02-03',
        '2027-02-04', '2027-02-05', '2027-02-06', '2027-02-07']);
    assert.equal(grid[3][6], '2027-02-28');
});

test('December 2026 and January 2027 stay in their own grids', () => {
    const december = monthGrid('2026-12-12');
    assert.deepEqual(december[0].slice(0, 2), [null, '2026-12-01']);
    assert.deepEqual(december.at(-1), ['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', null, null, null]);
    const january = monthGrid(shiftMonth('2026-12-01', 1));
    assert.deepEqual(january[0], [null, null, null, null, '2027-01-01', '2027-01-02', '2027-01-03']);
    assert.equal(january.at(-1)[6], '2027-01-31');
    assert.equal(shiftDays('2026-12-31', 1), '2027-01-01');
});

test('two-month calendars end with the selected final month and focus a visible date', () => {
    const december = ['2026-12-01', '2026-12-12'];
    assert.deepEqual(rangeCalendar(december, 2, '2026-12-12'), {
        month: '2026-11-01', cursor: '2026-12-12',
    });
    assert.deepEqual(rangeCalendar(['2026-12-29', '2027-01-03'], 2), {
        month: '2026-12-01', cursor: '2026-12-29',
    });
    const longRange = ['2026-10-01', '2026-12-12'];
    assert.deepEqual(rangeCalendar(longRange, 2, '2026-10-03'), {
        month: '2026-11-01', cursor: '2026-12-12',
    });
    assert.deepEqual(rangeCalendar(longRange, 1, '2026-12-12'), {
        month: '2026-10-01', cursor: '2026-10-01',
    });
});

test('every preset uses the server day and includes both endpoints', () => {
    assert.deepEqual(presets('2026-12-12'), [
        { label: 'Hari ini', range: ['2026-12-12', '2026-12-12'] },
        { label: '7 hari terakhir', range: ['2026-12-06', '2026-12-12'] },
        { label: 'Bulan ini', range: ['2026-12-01', '2026-12-12'] },
        { label: 'Bulan lalu', range: ['2026-11-01', '2026-11-30'] },
        { label: '30 hari terakhir', range: ['2026-11-13', '2026-12-12'] },
    ]);
    assert.deepEqual(presets('2027-01-01').map(({ range }) => range), [
        ['2027-01-01', '2027-01-01'],
        ['2026-12-26', '2027-01-01'],
        ['2027-01-01', '2027-01-01'],
        ['2026-12-01', '2026-12-31'],
        ['2026-12-03', '2027-01-01'],
    ]);
    assert.deepEqual(presets('2027-01-31')[3].range, ['2026-12-01', '2026-12-31']);
    assert.deepEqual(presets('2026-03-31')[3].range, ['2026-02-01', '2026-02-28']);
    assert.deepEqual(presets('2024-03-31')[3].range, ['2024-02-01', '2024-02-29']);
    assert.equal(shiftMonth('2027-01-31', 1), '2027-02-28');
});

test('ranges accept 93 inclusive days in either order', () => {
    assert.equal(inclusiveDays('2026-01-01', '2026-04-03'), 93);
    assert.equal(inclusiveDays('2026-04-03', '2026-01-01'), 93);
    assert.equal(inclusiveDays('2026-04-03', '2026-04-03'), 1);
    assert.equal(withinRangeLimit('2026-04-03', '2026-01-01'), true);
    assert.equal(withinRangeLimit('2026-01-01', '2026-04-04'), false);
    assert.equal(withinRangeLimit('2026-04-04', '2026-01-01'), false);
    assert.deepEqual(orderedRange('2026-04-03', '2026-01-01'), ['2026-01-01', '2026-04-03']);
});

test('labels use Indonesian weekdays and month names', () => {
    assert.deepEqual(WEEKDAYS, ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']);
    assert.equal(dayLabel('2026-12-06'), 'Minggu, 6 Desember 2026');
    assert.equal(monthLabel('2027-02-01'), 'Februari 2027');
    assert.equal(rangeLabel('2026-12-01', '2026-12-12'), '1 Des – 12 Des 2026');
    assert.equal(rangeLabel('2026-12-31', '2027-01-01'), '31 Des 2026 – 1 Jan 2027');
    assert.equal(rangeLabel('2026-08-01', '2026-08-01'), '1 Agt 2026');
});

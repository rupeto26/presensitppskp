export const MAX_RANGE_DAYS = 93;
export const WEEKDAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
const parts = date => date.split('-').map(Number);
const pad = (value, length = 2) => String(value).padStart(length, '0');
const ymd = (year, month, day) => `${pad(year, 4)}-${pad(month)}-${pad(day)}`;
const leap = year => year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
const monthLengths = year => [31, leap(year) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
const monthLength = (year, month) => monthLengths(year)[month - 1];

export const monthStart = date => `${date.slice(0, 7)}-01`;

export function rangeCalendar([start, end], monthCount, preferred = start) {
    const first = monthCount === 2 ? shiftMonth(monthStart(end), -1) : monthStart(start);
    const last = shiftMonth(first, monthCount - 1);
    const visible = date => monthStart(date) >= first && monthStart(date) <= last;
    return {
        month: first,
        cursor: [preferred, start, end].find(date => date >= start && date <= end && visible(date)),
    };
}

export function shiftMonth(date, offset) {
    const [year, month, day] = parts(date);
    const index = Math.max(0, Math.min(9999 * 12 + 11, year * 12 + month - 1 + offset));
    const targetYear = Math.floor(index / 12);
    const targetMonth = index % 12 + 1;
    return ymd(targetYear, targetMonth, Math.min(day, monthLength(targetYear, targetMonth)));
}

export function shiftDays(date, offset) {
    let [year, month, day] = parts(date);
    day += offset;
    while (day < 1) {
        if (year === 0 && month === 1) return '0000-01-01';
        if (--month === 0) {
            month = 12;
            year--;
        }
        day += monthLength(year, month);
    }
    while (day > monthLength(year, month)) {
        if (year === 9999 && month === 12) return '9999-12-31';
        day -= monthLength(year, month);
        if (++month === 13) {
            month = 1;
            year++;
        }
    }
    return ymd(year, month, day);
}

function ordinal(date) {
    const [year, month, day] = parts(date);
    const previousYear = year - 1;
    const previousMonths = monthLengths(year).slice(0, month - 1);
    return previousYear * 365 + Math.floor(previousYear / 4) - Math.floor(previousYear / 100)
        + Math.floor(previousYear / 400) + previousMonths.reduce((total, days) => total + days, day);
}

export const weekday = date => ((ordinal(date) - 1) % 7 + 7) % 7;
export const inclusiveDays = (start, end) => Math.abs(ordinal(end) - ordinal(start)) + 1;
export const withinRangeLimit = (start, end) => inclusiveDays(start, end) <= MAX_RANGE_DAYS;
export const orderedRange = (start, end) => start <= end ? [start, end] : [end, start];

export function monthGrid(date) {
    const [year, month] = parts(date);
    const first = weekday(monthStart(date));
    const length = monthLength(year, month);
    return Array.from({ length: Math.ceil((first + length) / 7) }, (_, row) =>
        Array.from({ length: 7 }, (_, column) => {
            const day = row * 7 + column - first + 1;
            return day >= 1 && day <= length ? ymd(year, month, day) : null;
        }));
}

export function presets(today) {
    const first = monthStart(today);
    const lastMonth = shiftDays(first, -1);
    return [
        { label: 'Hari ini', range: [today, today] },
        { label: '7 hari terakhir', range: [shiftDays(today, -6), today] },
        { label: 'Bulan ini', range: [first, today] },
        { label: 'Bulan lalu', range: [monthStart(lastMonth), lastMonth] },
        { label: '30 hari terakhir', range: [shiftDays(today, -29), today] },
    ];
}

export function monthLabel(date) {
    const [year, month] = parts(date);
    return `${months[month - 1]} ${year}`;
}

export function dayLabel(date) {
    return `${WEEKDAYS[weekday(date)]}, ${parts(date)[2]} ${monthLabel(date)}`;
}

export function rangeLabel(start, end) {
    const [firstYear, firstMonth, firstDay] = parts(start);
    const [lastYear, lastMonth, lastDay] = parts(end);
    const right = `${lastDay} ${shortMonths[lastMonth - 1]} ${lastYear}`;
    if (start === end) return right;
    const left = `${firstDay} ${shortMonths[firstMonth - 1]}${firstYear === lastYear ? '' : ` ${firstYear}`}`;
    return `${left} – ${right}`;
}

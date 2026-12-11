export function validityPreset(name, today) {
    if (name === 'open') return { from: today, until: '' };

    const date = new Date(`${today}T00:00:00Z`);
    if (name === 'week') date.setUTCDate(date.getUTCDate() + 6);
    if (name === 'month') {
        const day = date.getUTCDate();
        date.setUTCMonth(date.getUTCMonth() + 2, 0);
        date.setUTCDate(Math.min(day, date.getUTCDate()) - 1);
    }

    return { from: today, until: date.toISOString().slice(0, 10) };
}

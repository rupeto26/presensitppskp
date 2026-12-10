export function cameraStep({ modelReady, phase, error, saved }) {
    if (!modelReady || error || saved) return null;
    if (phase === 'turn') return 2;
    if (phase === 'return' || phase === 'verified') return 3;
    return 1;
}

const jakarta = { timeZone: 'Asia/Jakarta' };
const resultClock = new Intl.DateTimeFormat('id-ID', { ...jakarta, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
const resultCalendar = new Intl.DateTimeFormat('id-ID', { ...jakarta, dateStyle: 'full' });

export function resultSummary({ side, at, mode, officeName }) {
    // The attendance response serializes Jakarta wall time without an offset.
    const timestamp = new Date(at.includes(' ') ? at.replace(' ', 'T') + '+07:00' : at);
    const direction = side === 'in' ? 'masuk' : 'pulang';
    const [hour, minute] = resultClock.formatToParts(timestamp)
        .filter(part => part.type === 'hour' || part.type === 'minute')
        .map(part => part.value);

    return {
        title: `Presensi ${direction} tercatat`,
        time: `${hour}.${minute}`,
        date: resultCalendar.format(timestamp),
        place: mode === 'WFO' && officeName ? `${mode} · ${officeName}` : mode,
    };
}

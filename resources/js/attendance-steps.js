export function cameraStep({ modelReady, phase, error, saved }) {
    if (!modelReady || error || saved) return null;
    if (phase === 'turn') return 2;
    if (phase === 'return' || phase === 'verified') return 3;
    return 1;
}

const jakarta = { timeZone: 'Asia/Jakarta' };
const resultClock = new Intl.DateTimeFormat('id-ID', { ...jakarta, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
const resultCalendar = new Intl.DateTimeFormat('id-ID', { ...jakarta, dateStyle: 'full' });

export function resultSummary({ side, at, mode, officeName, wfhName }) {
    // The attendance response serializes Jakarta wall time without an offset.
    const timestamp = new Date(at.includes(' ') ? at.replace(' ', 'T') + '+07:00' : at);
    const direction = side === 'in' ? 'masuk' : 'pulang';
    const [hour, minute] = resultClock.formatToParts(timestamp)
        .filter(part => part.type === 'hour' || part.type === 'minute')
        .map(part => part.value);

    const location = mode === 'WFH' ? wfhName : officeName;
    return {
        title: `Presensi ${direction} tercatat`,
        time: `${hour}.${minute}`,
        date: resultCalendar.format(timestamp),
        place: location ? `${mode} · ${location}` : mode,
    };
}

export function distanceSummary(office, distance, wfhLocation, mode) {
    const inOffice = office && distance != null && distance <= office.radius_m;
    if (wfhLocation && (mode === 'WFH' || !inOffice)) {
        return { outside: false, label: `Di lokasi WFH: ${wfhLocation.name}` };
    }
    if (inOffice) return { outside: false, label: `${distance} m dari ${office.name}` };
    const label = office && distance != null
        ? `${distance} m dari ${office.name}, di luar radius`
        : 'Di luar radius lokasi WFH. Tidak ada kantor aktif.';
    return { outside: true, label };
}

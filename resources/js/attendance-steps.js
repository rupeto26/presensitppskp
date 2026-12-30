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

export function formatDistance(meters) {
    if (meters < 1000) return `${Math.round(meters)} m`;
    const km = meters / 1000;
    return `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: km < 10 ? 1 : 0 }).format(km)} km`;
}

function measure(sample, locations) {
    const rad = degrees => degrees * Math.PI / 180;
    return locations.map(location => {
        const lat = Number(location.latitude);
        const lng = Number(location.longitude);
        const a = Math.sin(rad(lat - sample.lat) / 2) ** 2
            + Math.cos(rad(lat)) * Math.cos(rad(sample.lat)) * Math.sin(rad(lng - sample.lng) / 2) ** 2;
        return { location, distance: Math.round(12742000 * Math.asin(Math.sqrt(Math.min(1, a)))) };
    }).sort((a, b) => a.distance - b.distance);
}

export function assessLocation(sample, offices, wfhLocations) {
    const measuredOffices = measure(sample, offices);
    const measuredWfh = measure(sample, wfhLocations);
    const { location: office = null, distance = null } = measuredOffices[0] ?? {};
    const possibleWfh = measuredWfh.some(({ location, distance }) => distance - sample.accuracy <= location.radius_m);
    const inOffice = office && distance <= office.radius_m;
    const wfhLocation = measuredWfh.find(({ location, distance }) => distance <= location.radius_m)?.location ?? null;
    const wfo = inOffice && (office.ip_is_office || office.wifi_outage);
    const networkAlert = inOffice && (wfo || !wfhLocation);
    const network = office?.ip_is_office ? 'Wi-Fi kantor'
        : networkAlert && office.wifi_outage ? 'Wi-Fi kantor sedang gangguan' : 'Bukan Wi-Fi kantor';
    const result = { office, distance, wfhLocation, mode: wfo ? 'WFO' : wfhLocation ? 'WFH' : null,
        network, networkWarning: networkAlert && !office.ip_is_office, state: 'continue' };

    if (!possibleWfh && measuredOffices.every(({ location, distance }) => distance - sample.accuracy > location.radius_m)) {
        const allowed = wfhLocations.length ? 'di kantor atau lokasi WFH Anda' : 'di kantor';
        return { ...result, state: 'outside', message: office
            ? `Anda ${formatDistance(distance)} dari ${office.name}. Presensi hanya bisa ${allowed}.`
            : 'Anda di luar lokasi presensi yang terdaftar.' };
    }
    if (!possibleWfh && inOffice && distance + sample.accuracy <= office.radius_m && !wfo) {
        return { ...result, state: 'network', message: 'Sambungkan ke Wi-Fi kantor untuk presensi WFO.' };
    }
    return result;
}

export function gpsAccuracyLimit(assessment, generalLimit, officeLimit) {
    return assessment?.mode === 'WFO' && assessment.office?.ip_is_office
        ? Math.max(generalLimit, officeLimit) : generalLimit;
}

export function distanceSummary(office, distance, wfhLocation, mode) {
    const inOffice = office && distance != null && distance <= office.radius_m;
    if (wfhLocation && (mode === 'WFH' || !inOffice)) {
        return { outside: false, label: `Di lokasi WFH: ${wfhLocation.name}` };
    }
    if (inOffice) return { outside: false, label: `${formatDistance(distance)} dari ${office.name}` };
    const label = office && distance != null
        ? `${formatDistance(distance)} dari ${office.name}, di luar radius`
        : 'Tidak ada kantor aktif';
    return { outside: true, label };
}

const number = String.raw`[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?`;
const pair = new RegExp(String.raw`^\s*(${number})(?:\s*,\s*|\s+)(${number})\s*$`, 'i');
const pin = new RegExp(String.raw`!3d(${number})!4d(${number})(?=[!/?#]|$)`, 'i');
const viewport = new RegExp(String.raw`@(${number}),(${number})(?=[,/?#]|$)`, 'i');

export function parseCoordinates(text) {
    if (typeof text !== 'string') return null;

    let match = text.match(pair);
    if (!match) {
        try {
            const url = new URL(text.trim());
            if (!['http:', 'https:'].includes(url.protocol)
                || !/^(?:www\.|maps\.)?google\.(?:com|[a-z]{2}|(?:com|co)\.[a-z]{2})$/i.test(url.hostname)
                || (!url.hostname.startsWith('maps.') && !/^\/maps(?:\/|$)/.test(url.pathname))) return null;

            const path = decodeURIComponent(url.pathname);
            match = url.searchParams.get('q')?.match(pair)
                ?? url.searchParams.get('ll')?.match(pair)
                ?? path.match(pin)
                ?? path.match(viewport);
        } catch {
            return null;
        }
    }

    if (!match) return null;
    const lat = Number(match[1]);
    const lng = Number(match[2]);
    return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? { lat, lng } : null;
}

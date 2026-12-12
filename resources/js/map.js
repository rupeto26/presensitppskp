import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import { reducedMotion } from './ui';
import { parseCoordinates } from './coordinates.js';

export function createMap(node, center, zoom, status) {
    status.textContent = 'Memuat peta…';
    const map = L.map(node, { zoomAnimation: false, fadeAnimation: false, markerZoomAnimation: false, inertia: !reducedMotion.matches }).setView(center, zoom);
    const panBy = map.panBy.bind(map);
    map.panBy = (offset, options) => panBy(offset, reducedMotion.matches ? { ...options, animate: false } : options);
    const updateInertia = () => {
        map.options.inertia = !reducedMotion.matches;
        if (reducedMotion.matches) map.stop();
    };
    reducedMotion.addEventListener('change', updateInertia);
    map.once('unload', () => reducedMotion.removeEventListener('change', updateInertia));
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    });
    let failed = false;
    tiles.on('tileerror', () => {
        failed = true;
        status.textContent = 'Peta dasar gagal dimuat.';
    });
    tiles.on('loading', () => {
        failed = false;
        status.textContent = 'Memuat peta…';
    });
    tiles.on('load', () => {
        if (!failed) status.textContent = '';
    });
    tiles.addTo(map);
    map.attributionControl.setPrefix(false);
    const zoomControls = map.zoomControl.getContainer();
    for (const [direction, label] of [['in', 'Perbesar peta'], ['out', 'Perkecil peta']]) {
        const control = zoomControls.querySelector('.leaflet-control-zoom-' + direction);
        control.setAttribute('aria-label', label);
        control.title = label;
    }
    return map;
}

function circle(map, center, radius, style = {}) {
    return L.circle(center, { radius, color: '#c8102e', weight: 3, fillOpacity: 0.15, ...style }).addTo(map);
}

export function attendanceMap(node, sample, office, status, wfhLocations, wfhLocation) {
    const position = [sample.lat, sample.lng];
    const map = createMap(node, position, 16, status);
    const marker = L.marker(position, {
        title: 'Posisi Anda',
        keyboard: false,
        icon: L.divIcon({ className: 'user-map-marker', iconSize: [24, 24] }),
    }).addTo(map);
    const markerNode = marker.getElement();
    markerNode.setAttribute('role', 'img');
    markerNode.setAttribute('aria-label', 'Posisi Anda');
    const wfhAreas = new Map();
    for (const location of wfhLocations) {
        const area = circle(map, [location.latitude, location.longitude], location.radius_m, { color: '#B8860B', dashArray: '6 5' });
        const label = document.createElement('span');
        label.textContent = location.name;
        area.bindTooltip(label);
        wfhAreas.set(location.id, area);
    }
    let bounds;
    let area;
    let currentOffice;
    let currentWfh;
    let radiusDrawn = false;
    const fit = () => map.fitBounds(bounds, { maxZoom: 19, padding: [16, 16], animate: false });
    const update = (sample, office, wfhLocation) => {
        const point = [sample.lat, sample.lng];
        marker.setLatLng(point);
        if (currentOffice !== office) {
            area?.remove();
            area = office ? circle(map, [office.latitude, office.longitude], office.radius_m, { color: '#332C2B' }) : null;
            const outline = area?.getElement();
            if (outline && !radiusDrawn) {
                outline.setAttribute('pathLength', '100');
                outline.classList.add('office-radius-enter');
                radiusDrawn = true;
            }
            for (const wfhArea of wfhAreas.values()) wfhArea.bringToFront();
        }
        const needsFit = !bounds || currentOffice !== office || currentWfh !== wfhLocation || !map.getBounds().contains(point);
        currentOffice = office;
        currentWfh = wfhLocation;
        bounds = L.latLngBounds([point]);
        const visibleArea = wfhAreas.get(wfhLocation?.id) ?? area;
        if (area) bounds.extend(area.getBounds());
        if (visibleArea) bounds.extend(visibleArea.getBounds());
        else if (!area) for (const wfhArea of wfhAreas.values()) bounds.extend(wfhArea.getBounds());
        if (needsFit) fit();
    };
    update(sample, office, wfhLocation);
    const resize = new ResizeObserver(() => {
        if (!node.clientWidth || !node.clientHeight) return;
        map.invalidateSize({ pan: false, animate: false });
        fit();
    });
    resize.observe(node);
    map.once('unload', () => resize.disconnect());
    return update;
}

export function officeMaps() {
    for (const node of document.querySelectorAll('[data-office-map]')) {
        if (node.hasAttribute('data-wfh-map')) {
            wfhMap(node);
            continue;
        }
        const form = node.closest('form');
        const drawer = node.closest('dialog');
        const status = form.querySelector('[data-map-status]');
        const lat = form.elements.latitude;
        const lng = form.elements.longitude;
        const radius = form.elements.radius_m;
        let map;
        let area;
        const coordinates = () => {
            if (!lat.value || !lng.value || !lat.validity.valid || !lng.validity.valid) return null;
            return [Number(lat.value), Number(lng.value)];
        };
        const refresh = (centerMap = false) => {
            area?.remove();
            const point = coordinates();
            if (!point) return;
            area = circle(map, point, radius.validity.valid && radius.value ? Number(radius.value) : 1);
            if (centerMap) map.fitBounds(area.getBounds(), { maxZoom: 16, padding: [20, 20], animate: false });
        };
        const open = () => {
            if (!drawer.open || form.hidden) return;
            if (map) {
                map.invalidateSize({ pan: false });
                return;
            }
            map = createMap(node, coordinates() ?? [-2.5, 118], 5, status);
            refresh(true);
            map.on('click', event => {
                lat.value = event.latlng.lat.toFixed(7);
                lng.value = L.Util.wrapNum(event.latlng.lng, [-180, 180], true).toFixed(7);
                refresh();
                form.querySelector('[data-office-coordinates]').textContent = 'Koordinat diisi dari titik yang dipilih.';
            });
            for (const field of [lat, lng, radius]) field.addEventListener('change', () => refresh(true));
        };
        drawer.addEventListener('toggle', open);
        open();
    }
}

function wfhMap(node) {
    const form = node.closest('form');
    const drawer = form.closest('dialog');
    const { latitude, longitude, radius_m: radius } = form.elements;
    const coordinates = form.querySelector('[data-wfh-coordinates]');
    const help = form.querySelector('[data-wfh-coordinate-help]');
    const pointLabel = form.querySelector('[data-office-coordinates]');
    const status = form.querySelector('[data-map-status]');
    let map;
    let marker;
    let area;

    const pointFromFields = () => parseCoordinates(`${latitude.value}, ${longitude.value}`);
    const updateRadius = () => {
        if (!map || !marker) return;
        if (!radius.value || !radius.validity.valid) {
            area?.remove();
            return;
        }
        const point = marker.getLatLng();
        if (area) {
            area.setLatLng(point).setRadius(Number(radius.value)).addTo(map);
        } else {
            area = circle(map, point, Number(radius.value), { interactive: false });
        }
    };
    const updatePointLabel = ({ lat, lng }) => {
        pointLabel.textContent = `Titik: ${lat.toFixed(5)}, ${lng.toFixed(5)}`;
        updateRadius();
    };
    const showPoint = point => {
        if (marker) {
            marker.setLatLng(point);
        } else {
            marker = L.marker(point, {
                alt: 'Titik WFH',
                draggable: true,
                icon: L.icon({ iconUrl: markerIcon, iconRetinaUrl: markerIcon2x, iconSize: [25, 41], iconAnchor: [12, 41] }),
            }).addTo(map);
            marker.on('drag', () => useMapPoint(marker.getLatLng(), false));
        }
        updatePointLabel(pointFromFields());
    };
    const savePoint = ({ lat, lng }) => {
        latitude.value = lat.toFixed(7);
        longitude.value = lng.toFixed(7);
    };
    const useMapPoint = (point, moveMarker = true) => {
        coordinates.value = '';
        coordinates.removeAttribute('aria-invalid');
        help.textContent = '';
        help.classList.remove('error');
        savePoint(point.wrap());
        if (moveMarker) showPoint(point);
        else updatePointLabel(pointFromFields());
    };

    coordinates.addEventListener('input', () => {
        const text = coordinates.value.trim();
        const point = parseCoordinates(text);
        const invalid = Boolean(text && !point);
        coordinates.setAttribute('aria-invalid', String(invalid));
        help.classList.toggle('error', invalid);
        help.textContent = invalid ? 'Format tidak dikenali. Contoh: -6.2088, 106.8456' : '';
        if (!point) return;

        savePoint(point);
        if (map) {
            showPoint(point);
            map.setView(point, 17, { animate: false });
        }
        help.textContent = 'Titik diambil dari teks yang ditempel.';
    });
    radius.addEventListener('input', updateRadius);

    const open = () => {
        if (!drawer.open || form.hidden) return;
        if (!map) {
            const point = pointFromFields();
            const center = parseCoordinates(`${node.dataset.centerLat}, ${node.dataset.centerLng}`);
            const zoom = point && coordinates.value ? 17 : 15;
            map = createMap(node, point ?? center ?? [-6.2088, 106.8456], zoom, status);
            if (point) showPoint(point);
            map.on('click', event => useMapPoint(event.latlng));
        }
        map.invalidateSize({ pan: false, animate: false });
    };
    drawer.addEventListener('toggle', open);
    form.addEventListener('wfh-form-shown', open);
    open();
}

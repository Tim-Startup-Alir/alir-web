import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { baseMap, drawCoverage, pinIcon } from '../landing/map';

const el = document.getElementById('posko-picker-map');
if (el) {
    const latInput = document.getElementById('latitude');
    const lngInput = document.getElementById('longitude');
    const radiusInput = document.getElementById('radius_m');

    const initLat = parseFloat(el.dataset.lat) || -6.8845858;
    const initLng = parseFloat(el.dataset.lng) || 109.6704618;
    const initRadius = parseInt(el.dataset.radius || '1500', 10) || 1500;
    let wilayah = [];
    try {
        wilayah = JSON.parse(el.dataset.wilayah || '[]');
    } catch {
        wilayah = [];
    }

    const map = baseMap(el, { center: [initLat, initLng], zoom: 14 });
    drawCoverage(map, wilayah);

    const marker = L.marker([initLat, initLng], { icon: pinIcon(), draggable: true }).addTo(map);
    const circle = L.circle([initLat, initLng], {
        radius: initRadius,
        color: '#14B8A6',
        weight: 2,
        dashArray: '6 6',
        fillColor: '#14B8A6',
        fillOpacity: 0.12,
        interactive: false,
    }).addTo(map);

    const syncFromLatLng = (lat, lng) => {
        if (Number.isNaN(lat) || Number.isNaN(lng)) return;
        marker.setLatLng([lat, lng]);
        circle.setLatLng([lat, lng]);
        if (latInput) latInput.value = lat.toFixed(7);
        if (lngInput) lngInput.value = lng.toFixed(7);
    };

    map.on('click', (e) => syncFromLatLng(e.latlng.lat, e.latlng.lng));
    marker.on('dragend', () => {
        const pos = marker.getLatLng();
        syncFromLatLng(pos.lat, pos.lng);
    });

    const syncFromInputs = () => {
        const lat = parseFloat(latInput?.value || '');
        const lng = parseFloat(lngInput?.value || '');
        const r = parseInt(radiusInput?.value || '1500', 10);
        if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
            marker.setLatLng([lat, lng]);
            circle.setLatLng([lat, lng]);
        }
        if (!Number.isNaN(r) && r >= 100) {
            circle.setRadius(r);
        }
    };

    latInput?.addEventListener('change', syncFromInputs);
    lngInput?.addEventListener('change', syncFromInputs);
    radiusInput?.addEventListener('input', syncFromInputs);
}

/* Peta Publik (PBI-9.1 & PBI-9.2): Leaflet + MarkerCluster, filter wilayah & status, layer posko izin publik. */
import L from './leaflet-global';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import { $, $$, esc, fmtDist, icons } from './util';
import { baseMap } from './map';
import { openLapor } from './lapor';

const mapRoot = document.getElementById('peta');
if (mapRoot) {
    const cfg = JSON.parse(document.getElementById('peta-publik-config')?.textContent || '{}');
    const urlLaporan = cfg.urlLaporan;
    const urlPosko = cfg.urlPosko;
    const urlDonasi = cfg.urlDonasi || '/donasi';

    const STATUS_META = {
        terverifikasi: { label: 'Terverifikasi', color: '#E5484D' },
        ditugaskan: { label: 'Ditugaskan', color: '#F5A524' },
        ditangani: { label: 'Ditangani', color: '#2F6FBF' },
        selesai: { label: 'Selesai', color: '#14B8A6' },
    };
    const SEV_COLOR = { ringan: '#14B8A6', sedang: '#F5A524', berat: '#E5484D' };

    const state = {
        status: '', // '' = semua status terverifikasi
        wilayah_id: '',
        selectedKey: null,
        reports: [],
        counts: {},
        poskos: [],
    };

    const sevIcon = (sev, selesai) => {
        const c = selesai ? '#94A3B8' : SEV_COLOR[sev] || '#E5484D';
        return L.divIcon({
            className: '',
            iconSize: [22, 22],
            html: `<div class="mk"><b style="background:${c};${selesai ? 'animation:none;opacity:0' : ''}"></b><i style="background:${c}"></i></div>`,
        });
    };

    const poskoIcon = () =>
        L.divIcon({
            className: '',
            iconSize: [28, 28],
            html: `<div style="width:28px;height:28px;border-radius:50%;background:#14B8A6;border:2px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.3);display:grid;place-items:center;color:#fff"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-6h6v6"/></svg></div>`,
        });

    const map = baseMap($('#map'), {
        center: cfg.center || [-6.8845858, 109.6704618],
        zoom: cfg.zoom || 13,
    });
    map.zoomControl?.setPosition('topright');

    const clusterGroup = L.markerClusterGroup({
        showCoverageOnHover: false,
        maxClusterRadius: 42,
    });
    map.addLayer(clusterGroup);

    const poskoLayer = L.layerGroup().addTo(map);
    const zoneLayer = L.layerGroup().addTo(map);
    const markerByKey = {};

    let tabsInitialized = false;
    const renderTabs = () => {
        const wrap = $('#mtabs');
        if (!wrap) return;

        if (!tabsInitialized) {
            tabsInitialized = true;
            const wilayahOpts = (cfg.wilayah || [])
                .map((w) => `<option value="${w.id}">Kel. ${esc(w.nama_kelurahan)}</option>`)
                .join('');

            const tabBtn = (key, label, color) =>
                `<button type="button" class="mt ${state.status === key ? 'on' : ''}" data-status="${esc(key)}" dusk="peta-tab-${key || 'semua'}">
                    <b>0</b>
                    <span>${color ? `<i style="background:${color}"></i>` : ''}${esc(label)}</span>
                </button>`;

            wrap.innerHTML = `
                <label class="small muted" style="display:flex;align-items:center;gap:8px;grid-column:1/-1">
                    Wilayah
                    <select class="input" id="map-area" dusk="peta-filter-wilayah" style="height:36px;padding:0 12px;font-size:13px">
                        <option value="">Semua kelurahan</option>
                        ${wilayahOpts}
                    </select>
                </label>
                ${tabBtn('', 'Semua', '#0B1E33')}
                ${Object.entries(STATUS_META)
                    .map(([k, m]) => tabBtn(k, m.label, m.color))
                    .join('')}
            `;

            $$('#mtabs .mt').forEach((b) => {
                b.onclick = () => {
                    state.status = b.dataset.status || '';
                    muatLaporan();
                };
            });
            const sel = $('#map-area');
            if (sel) {
                sel.onchange = (e) => {
                    state.wilayah_id = e.target.value;
                    muatLaporan();
                };
            }
        }

        const totalAll = Object.values(state.counts).reduce((a, b) => a + b, 0);
        $$('#mtabs .mt').forEach((b) => {
            const k = b.dataset.status || '';
            const count = k === '' ? totalAll : state.counts[k] ?? 0;
            const numEl = b.querySelector('b');
            if (numEl) numEl.textContent = String(count);
            b.classList.toggle('on', state.status === k);
        });
    };

    const renderList = () => {
        const listEl = $('#mlist');
        if (!listEl) return;
        if (!state.reports.length) {
            listEl.innerHTML = '<div class="empty">Belum ada titik banjir terverifikasi pada filter ini.</div>';
            return;
        }
        listEl.innerHTML = state.reports
            .map(
                (r) => `
            <button type="button" class="mr ${state.selectedKey === r.key ? 'on' : ''}" data-key="${esc(r.key)}">
                <span>
                    <b>Kel. ${esc(r.kelurahan)}</b>
                    <small>${esc(r.status_label)} &middot; ${esc(r.severity_label)} &middot; ${esc(r.waktu_relatif)}</small>
                </span>
                <span class="n">${r.jumlah_warga}<small> jiwa</small></span>
            </button>`
            )
            .join('');

        $$('#mlist .mr').forEach((b) => {
            b.onclick = () => pilihLaporan(b.dataset.key, true);
        });
    };

    const renderMarkers = () => {
        clusterGroup.clearLayers();
        Object.keys(markerByKey).forEach((k) => delete markerByKey[k]);

        state.reports.forEach((r) => {
            const m = L.marker([r.latitude, r.longitude], {
                icon: sevIcon(r.severity, r.status === 'selesai'),
            });
            m.on('click', () => pilihLaporan(r.key, false));
            markerByKey[r.key] = m;
            clusterGroup.addLayer(m);
        });
    };

    const pilihLaporan = (key, fly) => {
        const r = state.reports.find((x) => x.key === key);
        if (!r) return;
        state.selectedKey = key;
        renderList();

        if (fly) {
            map.flyTo([r.latitude, r.longitude], 15, { duration: 0.9 });
        }

        const focus = $('#mfocus');
        if (!focus) return;
        const meta = STATUS_META[r.status] || { label: r.status_label, color: '#E5484D' };
        const poskoText = r.posko_terdekat
            ? `${esc(r.posko_terdekat.nama)} &middot; ${fmtDist(r.posko_terdekat.jarak_m)}`
            : 'Belum ada posko publik terdekat';

        // S10: hanya kelurahan, status penanganan, keparahan, jiwa terdampak, waktu verifikasi (tanpa foto/kontak/catatan)
        focus.hidden = false;
        focus.innerHTML = `
            <div class="h">
                <div>
                    <div class="st"><i style="background:${meta.color}"></i>${esc(meta.label.toUpperCase())}</div>
                    <h3>Kel. ${esc(r.kelurahan)}</h3>
                    <small class="xs muted">Terverifikasi ${esc(r.waktu_relatif)}</small>
                </div>
                <button type="button" class="x" id="mfocus-close" aria-label="Tutup"><i data-lucide="x"></i></button>
            </div>
            <div class="g3">
                <div><b>${r.jumlah_warga}</b><small>Perkiraan jiwa</small></div>
                <div><b>${esc(r.severity_label)}</b><small>Keparahan</small></div>
            </div>
            <div class="row small" style="padding:0 18px 14px;gap:8px;color:#2A4560">
                <i data-lucide="tent" style="color:var(--coral-dark)"></i>
                <span>${poskoText}</span>
            </div>
            <div class="ac">
                <a href="https://www.google.com/maps/dir/?api=1&destination=${r.latitude},${r.longitude}" target="_blank" rel="noopener noreferrer">
                    Arahkan<i data-lucide="navigation"></i>
                </a>
                <a class="c" href="${esc(urlDonasi)}">Bantu<i data-lucide="hand-heart"></i></a>
            </div>
        `;
        $('#mfocus-close')?.addEventListener('click', () => {
            focus.hidden = true;
            state.selectedKey = null;
            renderList();
        });
        icons();
    };

    const muatLaporan = async () => {
        if (!urlLaporan) return;
        const params = new URLSearchParams();
        if (state.wilayah_id) params.set('wilayah_id', state.wilayah_id);
        if (state.status) params.set('status', state.status);

        const b = map.getBounds();
        if (b) {
            params.set('south', b.getSouth().toFixed(4));
            params.set('west', b.getWest().toFixed(4));
            params.set('north', b.getNorth().toFixed(4));
            params.set('east', b.getEast().toFixed(4));
        }

        try {
            const res = await fetch(`${urlLaporan}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const json = await res.json();
            state.reports = json.data || [];
            state.counts = json.counts || {};
            renderTabs();
            renderList();
            renderMarkers();
        } catch (e) {
            console.error('[ALIR peta publik]', e);
        }
    };

    const muatPosko = async () => {
        if (!urlPosko) return;
        try {
            const res = await fetch(urlPosko, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            state.poskos = json.data || [];
            poskoLayer.clearLayers();
            zoneLayer.clearLayers();

            state.poskos.forEach((p) => {
                L.circle([p.latitude, p.longitude], {
                    radius: p.radius_m,
                    color: '#14B8A6',
                    weight: 1.5,
                    dashArray: '6 6',
                    fillColor: '#14B8A6',
                    fillOpacity: 0.09,
                    interactive: false,
                }).addTo(zoneLayer);

                L.marker([p.latitude, p.longitude], { icon: poskoIcon() })
                    .bindPopup(`<b>${esc(p.nama)}</b><br>${esc(p.komunitas)}<br>Radius layanan ${p.radius_m} m`)
                    .addTo(poskoLayer);
            });
        } catch (e) {
            console.error('[ALIR posko publik]', e);
        }
    };

    const bindToggle = (id, layer) => {
        const btn = document.getElementById(id);
        if (!btn) return;
        btn.onclick = () => {
            btn.classList.toggle('on');
            if (btn.classList.contains('on')) {
                layer.addTo(map);
            } else {
                map.removeLayer(layer);
            }
        };
    };

    bindToggle('tg-posko', poskoLayer);
    bindToggle('tg-zone', zoneLayer);
    document.getElementById('mnew')?.addEventListener('click', openLapor);

    let debounceTimer;
    map.on('moveend', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(muatLaporan, 260);
    });

    renderTabs();
    muatPosko();
    muatLaporan();
}

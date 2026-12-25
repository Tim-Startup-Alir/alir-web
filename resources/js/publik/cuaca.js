/* Halaman Cuaca (PBI-9.3): menampilkan data prakiraan 3 jam resmi BMKG dari server (S2, S3, NFR-08). */
import { $, $$, esc, icons } from '../landing/util';
import { withProgress } from '../landing/nprogress';
import { mountReveal } from '../landing/reveal';
import { rain } from './fx';

const cfg = JSON.parse(document.getElementById('cuaca-config')?.textContent || '{}');
const WILAYAH = Array.isArray(cfg.wilayah) ? cfg.wilayah : [];
const MARITIM = cfg.maritim && typeof cfg.maritim === 'object' ? cfg.maritim : {};

rain($('#rain'), { n: 120 });

let activeIdx = 0;

function renderWilayah(idx) {
    const w = WILAYAH[idx];
    if (!w) return;

    $('#upd').textContent = w.diperbarui_label || 'Belum tersedia';
    $('#upd-badge').textContent = w.cadangan && w.tersedia ? ' · data terakhir tersimpan' : '';

    const k = w.terkini;
    $('#temp').textContent = k && k.suhu_c !== null ? `${k.suhu_c}°` : '--°';
    $('#hero-icon-wrap').innerHTML = `<i data-lucide="${esc(k?.ikon || 'cloud')}" class="bob big-ic"></i>`;
    $('#cond').textContent = k ? k.kondisi : 'Data cuaca BMKG belum tersedia';
    $('#hl').textContent = k
        ? `Kelembapan ${k.kelembaban ?? '-'}% · Angin ${k.kecepatan_angin_kmh ?? '-'} km/j · Hujan ${k.curah_hujan_mm ?? 0} mm`
        : 'Menunggu pembaruan data dari API terbuka BMKG.';

    const slots = Array.isArray(w.prakiraan_3jam) ? w.prakiraan_3jam : [];
    $('#hourly').innerHTML = slots.length
        ? slots
              .map(
                  (s, i) => `
                <div class="hr ${i === 0 ? 'now' : ''}" style="--i:${i}">
                    <span>${i === 0 ? 'Kini' : esc(s.jam)}</span>
                    <i data-lucide="${esc(s.ikon || 'cloud')}" style="color:${i === 0 ? '#FF8A63' : 'var(--water-deep)'}"></i>
                    <b>${s.suhu_c !== null ? `${s.suhu_c}&deg;` : '--&deg;'}</b>
                    <em>${esc(s.tanggal || '')}</em>
                </div>`
              )
              .join('')
        : '<div class="empty" style="width:100%">Prakiraan 3 jam belum tersedia untuk wilayah ini.</div>';

    const daily = Array.isArray(w.prakiraan_harian) ? w.prakiraan_harian : [];
    $('#daily').innerHTML = daily.length
        ? daily
              .map((d, i) => {
                  const min = d.suhu_min ?? 24;
                  const max = d.suhu_max ?? 32;
                  const pct = Math.max(18, Math.min(100, (max - 20) * 8));
                  return `
                    <div class="dy" style="--i:${i}">
                        <b>${esc(d.label)}</b>
                        <i data-lucide="${esc(d.ikon || 'cloud')}"></i>
                        <span class="rg"><i style="--i:${i};left:0;width:${pct}%"></i></span>
                        <b>${min}&ndash;${max}&deg;</b>
                    </div>`;
              })
              .join('')
        : '<div class="empty">Prakiraan harian belum tersedia.</div>';

    $('#tiles').innerHTML = [
        ['droplets', 'KELEMBAPAN', k?.kelembaban !== null && k?.kelembaban !== undefined ? `${k.kelembaban}%` : '-', 'Data BMKG'],
        ['wind', 'ANGIN', k?.kecepatan_angin_kmh !== null && k?.kecepatan_angin_kmh !== undefined ? `${k.kecepatan_angin_kmh} km/j` : '-', 'Kecepatan permukaan'],
        ['cloud-rain', 'CURAH HUJAN', k?.curah_hujan_mm !== null && k?.curah_hujan_mm !== undefined ? `${k.curah_hujan_mm} mm` : '0 mm', 'Prakiraan slot 3 jam'],
        ['map-pin', 'KODE WILAYAH', esc(w.kode_adm4 || '-'), `Kel. ${esc(w.nama)} (${esc(w.kecamatan || '')})`],
    ]
        .map(
            (t) => `<div class="tile"><span class="l"><i data-lucide="${t[0]}"></i>${t[1]}</span><b style="font-size:${t[0] === 'map-pin' ? '20px' : '32px'}">${t[2]}</b><small>${t[3]}</small></div>`
        )
        .join('');

    icons();
}

$$('#locs .loc').forEach((b) => {
    b.onclick = () =>
        withProgress(() => {
            activeIdx = +b.dataset.i;
            $$('#locs .loc').forEach((x) => x.classList.toggle('on', x === b));
            renderWilayah(activeIdx);
        }, 250);
});

renderWilayah(0);
renderPasangSurut();
renderKalenderBulan();
mountReveal();

function smoothSvgPath(pts) {
    if (pts.length < 2) return '';
    let d = `M${pts[0].x.toFixed(1)},${pts[0].y.toFixed(1)}`;
    for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[i === 0 ? i : i - 1];
        const p1 = pts[i];
        const p2 = pts[i + 1];
        const p3 = pts[i + 2 < pts.length ? i + 2 : i + 1];
        const cp1x = p1.x + (p2.x - p0.x) / 6;
        const cp1y = p1.y + (p2.y - p0.y) / 6;
        const cp2x = p2.x - (p3.x - p1.x) / 6;
        const cp2y = p2.y - (p3.y - p1.y) / 6;
        d += ` C${cp1x.toFixed(1)},${cp1y.toFixed(1)} ${cp2x.toFixed(1)},${cp2y.toFixed(1)} ${p2.x.toFixed(1)},${p2.y.toFixed(1)}`;
    }
    return d;
}

function renderPasangSurut() {
    const svg = $('#tide');
    const slider = $('#tslide');
    const perJam = Array.isArray(MARITIM.per_jam_24) ? MARITIM.per_jam_24 : [];
    if (!svg || !perJam.length) return;

    const W = 840;
    const H = 240;
    const padL = 52;
    const padR = 24;
    const padT = 22;
    const padB = 34;

    const values = perJam.map((p) => Number(p.pasang_m ?? 0));
    const robThreshold = 1.0;
    let minV = Math.min(...values, 0);
    let maxV = Math.max(...values, robThreshold);
    const span = Math.max(0.2, maxV - minV);
    minV -= span * 0.1;
    maxV += span * 0.12;

    const mapX = (i) => padL + (i / Math.max(1, perJam.length - 1)) * (W - padL - padR);
    const mapY = (v) => padT + ((maxV - v) / (maxV - minV)) * (H - padT - padB);
    const fmtM = (v) => Number(v).toFixed(2).replace('.', ',');

    const pts = perJam.map((p, i) => ({
        x: mapX(i),
        y: mapY(Number(p.pasang_m ?? 0)),
        raw: p,
    }));

    const linePath = smoothSvgPath(pts);
    const baseLineY = (H - padB).toFixed(1);
    const areaPath = `${linePath} L${pts[pts.length - 1].x.toFixed(1)},${baseLineY} L${pts[0].x.toFixed(1)},${baseLineY} Z`;

    const yRob = mapY(robThreshold);
    const robLine = `<line x1="${padL}" y1="${yRob.toFixed(1)}" x2="${W - padR}" y2="${yRob.toFixed(1)}" stroke="#E5484D" stroke-width="1.5" stroke-dasharray="6 6"/>
        <text x="6" y="${(yRob + 4).toFixed(1)}" fill="#FCA5A5" font-size="11" font-weight="800">1,0 m</text>`;

    const yZero = mapY(0);
    const zeroLine = `<line x1="${padL}" y1="${yZero.toFixed(1)}" x2="${W - padR}" y2="${yZero.toFixed(1)}" stroke="rgba(248,250,252,.22)" stroke-dasharray="4 4" stroke-width="1"/>
        <text x="6" y="${(yZero + 4).toFixed(1)}" fill="rgba(248,250,252,.55)" font-size="11" font-weight="700">0,0 m</text>`;

    const peakIdx = values.reduce((best, val, idx) => (val > values[best] ? idx : best), 0);
    const peakPt = pts[peakIdx];

    const ticks = perJam
        .map((p, i) => ({ p, i, pt: pts[i] }))
        .filter(({ i }) => i % 3 === 0 || i === perJam.length - 1)
        .map(
            ({ p, pt }) =>
                `<text x="${pt.x.toFixed(1)}" y="${H - 10}" text-anchor="middle" fill="rgba(248,250,252,.6)" font-size="11" font-weight="700">${esc(p.jam_label)}</text>`
        )
        .join('');

    svg.innerHTML = `
        <defs>
            <linearGradient id="tideGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#FF6A3D" stop-opacity="0.45"/>
                <stop offset="100%" stop-color="#FF6A3D" stop-opacity="0.0"/>
            </linearGradient>
        </defs>
        ${zeroLine}
        ${robLine}
        <path d="${areaPath}" fill="url(#tideGrad)"/>
        <path d="${linePath}" fill="none" stroke="#FF6A3D" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="${peakPt.x.toFixed(1)}" cy="${peakPt.y.toFixed(1)}" r="4.5" fill="#FF6A3D" stroke="#F8FAFC" stroke-width="2"/>
        <line id="t-guide" x1="${pts[0].x.toFixed(1)}" y1="${padT - 8}" x2="${pts[0].x.toFixed(1)}" y2="${H - padB}" stroke="rgba(248,250,252,.35)" stroke-width="1.5"/>
        <circle id="t-dot" cx="${pts[0].x.toFixed(1)}" cy="${pts[0].y.toFixed(1)}" r="8" fill="#0B1E33" stroke="#F5F7FA" stroke-width="3"/>
        ${ticks}
    `;

    const pilihJam = (idx) => {
        const i = Math.max(0, Math.min(perJam.length - 1, idx));
        const item = perJam[i];
        const pt = pts[i];
        const detailEl = $('#tide-detail');
        const metaEl = $('#tide-meta');
        const badgeEl = $('#tide-time-badge');
        const dotEl = $('#t-dot');
        const guideEl = $('#t-guide');

        const val = Number(item.pasang_m ?? 0);
        if (detailEl) {
            detailEl.textContent = `${fmtM(val)} m`;
            detailEl.style.color = val >= robThreshold ? '#FF6A3D' : '#F5F7FA';
        }
        if (badgeEl) {
            badgeEl.textContent = `${item.jam_label} WIB`;
        }
        if (metaEl) {
            const gel = item.tinggi_gelombang_m !== null && item.tinggi_gelombang_m !== undefined
                ? `${Number(item.tinggi_gelombang_m).toFixed(1).replace('.', ',')} m (${item.kategori_gelombang || '-'})`
                : '-';
            const arus = item.arus_ms !== null && item.arus_ms !== undefined
                ? `${fmtM(item.arus_ms)} m/dt ke ${item.arus_arah || '-'}`
                : '-';
            const cuaca = item.cuaca ? `${item.cuaca}${item.suhu_c !== null ? ` · ${item.suhu_c}°C` : ''}` : '';
            metaEl.textContent = `${item.hari_label}, ${item.jam_label} WIB · Gelombang ${gel} · Arus ${arus}${cuaca ? ` · ${cuaca}` : ''}`;
        }
        if (dotEl && guideEl) {
            dotEl.setAttribute('cx', pt.x.toFixed(1));
            dotEl.setAttribute('cy', pt.y.toFixed(1));
            guideEl.setAttribute('x1', pt.x.toFixed(1));
            guideEl.setAttribute('x2', pt.x.toFixed(1));
        }
    };

    const nowMs = Date.now();
    const currentIdx = perJam.reduce((best, item, idx) => {
        const ts = Date.parse(item.waktu_iso || '');
        const bestTs = Date.parse(perJam[best]?.waktu_iso || '');
        if (Number.isNaN(ts)) return best;
        if (Number.isNaN(bestTs)) return idx;
        return Math.abs(ts - nowMs) < Math.abs(bestTs - nowMs) ? idx : best;
    }, 0);

    if (slider) {
        slider.max = String(perJam.length - 1);
        slider.value = String(currentIdx);
        slider.oninput = (e) => pilihJam(Number(e.target.value));
    }

    pilihJam(currentIdx);
}

function renderKalenderBulan() {
    const grid = $('#rob-cal-bulan');
    const detail = $('#rob-day-pick');
    const harian = Array.isArray(MARITIM.harian) ? MARITIM.harian : [];
    const kalHari = Array.isArray(MARITIM.kalender_bulan?.hari) ? MARITIM.kalender_bulan.hari : [];
    if (!grid || !detail) return;

    const harianMap = Object.fromEntries(harian.map((h) => [h.tanggal, h]));
    const kalMap = Object.fromEntries(kalHari.map((k) => [k.tanggal, k]));
    const fmt = (n, dec = 2) => (n === null || n === undefined ? '-' : Number(n).toFixed(dec).replace('.', ','));

    const tglAwal = harian[0]?.tanggal || null;
    const tglAkhir = harian.length ? harian[harian.length - 1].tanggal : null;
    const rentangLabel = harian.length
        ? `${harian[0].hari_label} s.d. ${harian[harian.length - 1].hari_label}`
        : '4 hari ke depan';

    const pilihTanggal = (tgl) => {
        if (!tgl) return;
        $$('#rob-cal-bulan .cd[data-tgl], #kalender-4hari .cd-extra[data-tgl]').forEach((btn) => {
            const aktif = btn.dataset.tgl === tgl;
            btn.classList.toggle('sel', aktif);
            btn.setAttribute('aria-selected', aktif ? 'true' : 'false');
        });

        const h = harianMap[tgl];
        if (h) {
            const st = h.rob_status || 'aman';
            detail.className = `pick s-${esc(st)}`;

            const areaPekalongan = Array.isArray(h.rob_pekalongan_area) ? h.rob_pekalongan_area : [];
            const areaJateng = Array.isArray(h.rob_jateng_area) ? h.rob_jateng_area : [];

            let catatanRob = 'Tidak ada wilayah pesisir Jawa Tengah tercantum dalam peringatan dini rob BMKG pada tanggal ini.';
            if (st === 'tidak_tersedia') {
                catatanRob = 'Informasi peringatan rob untuk tanggal ini belum tersedia.';
            } else if (areaPekalongan.length) {
                catatanRob = `Tercantum di BMKG pada tanggal ini: ${areaPekalongan.map(esc).join(', ')}.`;
            } else if (areaJateng.length) {
                catatanRob = `Pekalongan tidak tercantum pada tanggal ini. Wilayah Jateng tercantum: ${areaJateng.slice(0, 5).map(esc).join(', ')}.`;
            }

            const arusArah = h.arus_arah ? ` ke ${esc(h.arus_arah)}` : '';
            detail.innerHTML = `
                <div class="d">${esc((h.hari_label || tgl).toUpperCase())} &middot; ${esc((h.resolusi_label || 'BMKG MARITIM').toUpperCase())}</div>
                <div class="p">${fmt(h.pasang_tertinggi_m)} m</div>
                <div class="small" style="margin-top:4px;opacity:.85">
                    pasang tertinggi &middot; pukul ${esc(h.jam_pasang_tertinggi || '-')} WIB
                </div>
                <div class="ch"><span>${esc(h.rob_label || 'BMKG Maritim')}</span></div>
                <div class="small" style="margin-top:14px;line-height:1.6">
                    <div>Surut terendah: <strong>${fmt(h.pasang_terendah_m)} m</strong> (${esc(h.jam_pasang_terendah || '-')} WIB)</div>
                    <div>Gelombang maks: <strong>${fmt(h.gelombang_maks_m, 1)} m</strong> (${esc(h.kategori_gelombang || '-')})</div>
                    <div>Arus maks: <strong>${fmt(h.arus_maks_ms)} m/dt</strong>${arusArah}</div>
                </div>
                <p class="xs muted" style="margin-top:12px;line-height:1.55">${catatanRob}</p>
            `;
            return;
        }

        const metaKal = kalMap[tgl];
        const judulTgl = (metaKal?.tanggal_panjang || tgl).toUpperCase();
        const isMasaLalu = tgl < (MARITIM.kalender_bulan?.hari_ini || '');
        const belumAdaPrakiraan = !tglAwal;

        detail.className = 'pick s-kosong';
        detail.innerHTML = `
            <div class="d">${esc(judulTgl)}</div>
            <div class="p" style="font-size:32px;line-height:1.15;margin-top:12px">Data belum tersedia</div>
            <div class="small muted" style="margin-top:6px">
                ${belumAdaPrakiraan ? 'Menunggu prakiraan terbaru BMKG Maritim' : 'Di luar jangkauan prakiraan 4 hari BMKG Maritim'}
            </div>
            <div class="ch"><span>${belumAdaPrakiraan ? 'Data terkini belum tersedia' : 'Sesuai rentang data BMKG'}</span></div>
            <p class="xs muted" style="margin-top:14px;line-height:1.6">
                ${isMasaLalu
                    ? 'Tanggal ini sudah berlalu. Arsip historis pasang surut harian tidak tersedia pada endpoint real-time BMKG.'
                    : belumAdaPrakiraan
                        ? 'Prakiraan terkini belum berhasil diperoleh. Data lama yang sudah kedaluwarsa tidak ditampilkan sebagai prakiraan hari ini.'
                        : `Data yang berhasil diterima tersedia untuk ${esc(rentangLabel)}. Tanggal ini belum tercakup. Data akan tampil setelah pembaruan BMKG berhasil diterima.`
                }
            </p>
            ${tglAwal ? `<button type="button" id="btn-kembali-4hari" class="btn btn-g btn-sm" style="margin-top:14px">Lihat tanggal tersedia (${esc(harian[0].hari_label)})</button>` : ''}
        `;

        const backBtn = $('#btn-kembali-4hari');
        if (backBtn && tglAwal) {
            backBtn.onclick = () => pilihTanggal(tglAwal);
        }
    };

    $$('#rob-cal-bulan .cd[data-tgl], #kalender-4hari .cd-extra[data-tgl]').forEach((btn) => {
        btn.onclick = () => pilihTanggal(btn.dataset.tgl);
    });

    pilihTanggal(harianMap[MARITIM.kalender_bulan?.hari_ini] ? MARITIM.kalender_bulan.hari_ini : tglAwal || MARITIM.kalender_bulan?.hari_ini);
}

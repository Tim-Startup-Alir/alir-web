/* Halaman Cuaca (PBI-9.3): menampilkan data prakiraan 3 jam resmi BMKG dari server (S2, S3, NFR-08). */
import { $, $$, esc, icons } from '../landing/util';
import { withProgress } from '../landing/nprogress';
import { mountReveal } from '../landing/reveal';
import { rain } from './fx';

const cfg = JSON.parse(document.getElementById('cuaca-config')?.textContent || '{}');
const WILAYAH = Array.isArray(cfg.wilayah) ? cfg.wilayah : [];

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
mountReveal();

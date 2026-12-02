/* Grafik Chart.js, timeline batch transparansi, dan lightbox galeri (PBI-9.3). */
import Chart from 'chart.js/auto';
import { $, $$, esc, icons } from './util';
import { openModal, closeModal } from './modal';

const chartCfgEl = document.getElementById('transparansi-chart-config');
if (chartCfgEl) {
    let cfg = {};
    try {
        cfg = JSON.parse(chartCfgEl.textContent || '{}');
    } catch {
        cfg = {};
    }

    const keuanganCanvas = document.getElementById('chart-donasi-belanja');
    if (keuanganCanvas && cfg.keuangan) {
        new Chart(keuanganCanvas, {
            type: 'bar',
            data: {
                labels: cfg.keuangan.labels || [],
                datasets: [
                    {
                        label: 'Donasi Masuk (Rp)',
                        data: cfg.keuangan.masuk || [],
                        backgroundColor: '#14B8A6',
                        borderRadius: 8,
                    },
                    {
                        label: 'Dana Dibelanjakan (Rp)',
                        data: cfg.keuangan.belanja || [],
                        backgroundColor: '#FF6A3D',
                        borderRadius: 8,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                },
                scales: {
                    y: { beginAtZero: true },
                },
            },
        });
    }

    const sebaranCanvas = document.getElementById('chart-sebaran-laporan');
    if (sebaranCanvas && cfg.sebaran) {
        const warna = {
            terverifikasi: '#E5484D',
            ditugaskan: '#F5A524',
            ditangani: '#569CEB',
            selesai: '#14B8A6',
        };
        const datasets = (cfg.sebaran.series || []).map((s) => ({
            label: s.label,
            data: s.data,
            backgroundColor: warna[s.status] || '#0B1E33',
            borderRadius: 6,
        }));

        new Chart(sebaranCanvas, {
            type: 'bar',
            data: {
                labels: cfg.sebaran.labels || [],
                datasets,
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                },
                scales: {
                    x: { stacked: true },
                    y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });
    }
}

// Timeline batch distribusi di Landing Page (#transparansi)
const batchCfgEl = document.getElementById('transparansi-batch-config');
if (batchCfgEl) {
    let batches = [];
    try {
        batches = JSON.parse(batchCfgEl.textContent || '[]');
    } catch {
        batches = [];
    }

    if (batches.length) {
        let selected = batches[0].kode_batch;

        const renderTabs = () => {
            const tabsEl = $('#btabs');
            if (!tabsEl) return;
            tabsEl.innerHTML = batches
                .map(
                    (b) => `
                <button type="button" class="bb ${b.kode_batch === selected ? 'on' : ''}" data-batch="${esc(b.kode_batch)}">
                    <small>${esc(b.kode_batch)} &middot; ${esc(b.tanggal)}</small>
                    <b>${esc(b.item)} (${b.jumlah})</b>
                </button>`
                )
                .join('');

            $$('#btabs .bb').forEach((btn) => {
                btn.onclick = () => {
                    selected = btn.dataset.batch;
                    renderTabs();
                    renderDetail();
                };
            });
        };

        const renderDetail = () => {
            const detEl = $('#bdet');
            if (!detEl) return;
            const b = batches.find((x) => x.kode_batch === selected) || batches[0];
            const step = (i, ic, judul, val, meta, done = true) => `
                <div class="ts" style="animation-delay:${i * 0.12}s">
                    <span class="o ${done ? '' : 'pend'}"><i data-lucide="${ic}"></i></span>
                    <div class="t">${judul}</div>
                    ${val}
                    <div class="m">${meta}</div>
                </div>`;

            const pembelianHtml = b.wishlist
                ? `${esc(b.wishlist)} &middot; ${esc(b.vendor || 'Logistik Posko')}${b.invoice ? ' &middot; ' + esc(b.invoice) : ''}`
                : 'Dari stok / permintaan logistik komunitas';

            const mediaHtml = b.dokumentasi_url
                ? b.is_video
                    ? `<video src="${esc(b.dokumentasi_url)}" controls class="h-full w-full object-cover"></video>`
                    : `<img class="gs" src="${esc(b.dokumentasi_url)}" alt="Dokumentasi ${esc(b.kode_batch)}" loading="lazy">`
                : `<div class="p-6 text-center text-sm font-semibold text-s-500">Dokumentasi lapangan sedang menunggu unggahan atau moderasi admin.</div>`;

            detEl.innerHTML = `
                <div class="tl">
                    ${step(0, 'shopping-bag', 'SUMBER BARANG', `<div class="v2">${esc(b.item)} (${b.jumlah})</div>`, pembelianHtml, true)}
                    ${step(1, 'map-pin', 'LOKASI DISTRIBUSI', `<div class="v2">${esc(b.lokasi)}</div>`, `${esc(b.tanggal)} &middot; ${esc(b.komunitas)}`, true)}
                    ${step(2, b.dokumentasi_ada ? 'camera' : 'hourglass', 'DOKUMENTASI', `<div style="margin-top:4px">${b.dokumentasi_ada ? esc(b.dokumentasi_ket || 'Dokumentasi penyaluran telah diverifikasi admin.') : 'Menunggu dokumentasi relawan lolos moderasi.'}</div>`, '', b.dokumentasi_ada)}
                </div>
                <figure>
                    <div class="pic">${mediaHtml}</div>
                    <figcaption>
                        <span>${esc(b.kode_batch)} &middot; ${esc(b.item)}</span>
                        <span class="row" style="gap:6px"><i data-lucide="badge-check" style="width:13px;height:13px"></i>${b.dokumentasi_ada ? 'Moderasi Disetujui' : 'Dalam proses'}</span>
                    </figcaption>
                </figure>`;
            icons();
        };

        renderTabs();
        renderDetail();
    }
}

// Lightbox galeri bukti aksi relawan di landing page
$$('#gallery .im[data-media]').forEach((card) => {
    card.onclick = () => {
        const src = card.dataset.media;
        const caption = card.dataset.caption || 'Dokumentasi lapangan';
        if (!src) return;
        const modal = openModal(
            `<div class="lb-h"><b>${esc(caption)}</b><button type="button" class="lp-x" data-close-lb aria-label="Tutup"><i data-lucide="x"></i></button></div>
             <img class="lb-img" src="${esc(src)}" alt="${esc(caption)}">`,
            { cls: 'lightbox' }
        );
        modal.querySelector('[data-close-lb]')?.addEventListener('click', () => closeModal(modal));
        icons();
    };
});

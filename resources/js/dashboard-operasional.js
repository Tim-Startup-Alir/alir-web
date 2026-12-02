import Chart from 'chart.js/auto';

const palet = ['#0f766e', '#f97316', '#dc2626', '#2563eb', '#7c3aed', '#0891b2', '#64748b'];

function buatGrafik(id, tipe) {
    const canvas = document.getElementById(id);
    if (!canvas) return;

    const labels = JSON.parse(canvas.dataset.labels || '[]');
    const values = JSON.parse(canvas.dataset.values || '[]');
    new Chart(canvas, {
        type: tipe,
        data: { labels, datasets: [{ label: 'Jumlah', data: values, backgroundColor: palet, borderColor: '#fff', borderWidth: 2 }] },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: tipe === 'doughnut', position: 'bottom' } },
            scales: tipe === 'bar' ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {},
        },
    });
}

buatGrafik('grafik-status-laporan', 'bar');
buatGrafik('grafik-stage-penugasan', 'doughnut');

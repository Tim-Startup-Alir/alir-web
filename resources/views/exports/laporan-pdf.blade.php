<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>ALIR - {{ $ringkasan['judul'] }}</title>
    <style>
        @page { margin: 24px 28px 42px; }
        body { font-family: "DejaVu Sans", sans-serif; color: #1f2937; font-size: 9px; }
        h1 { color: #0f766e; font-size: 17px; margin: 0 0 5px; }
        h2 { color: #115e59; font-size: 12px; margin: 16px 0 6px; }
        p { margin: 3px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 7px; }
        th, td { border: 1px solid #cbd5e1; padding: 4px; text-align: left; }
        th { background: #e2f1ef; }
        .ringkasan { background: #f1f5f9; padding: 8px; margin-top: 10px; }
        .kosong { color: #64748b; font-style: italic; }
    </style>
</head>
<body>
    <h1>ALIR - Aplikasi Logistik Informasi dan Relawan Banjir</h1>
    <h2>{{ $ringkasan['judul'] }}</h2>
    <p>Filter: {{ $ringkasan['filter'] === [] ? 'Semua data' : collect($ringkasan['filter'])->map(fn ($nilai, $label) => $label.': '.$nilai)->implode(', ') }}</p>
    <p>Total baris: {{ $ringkasan['baris'] }}</p>
    <p>Dicetak oleh {{ $namaPengguna }} pada {{ $waktuEkspor->format('d-m-Y H:i') }}</p>

    @foreach ($ringkasan['sheets'] as $judulTabel => $baris)
        <h2>{{ $judulTabel }}</h2>
        @if ($baris === [])
            <p class="kosong">Belum ada data.</p>
        @else
            @if ($judulTabel === 'Stok')
                <div class="ringkasan">Aman: {{ collect($baris)->where('Level', 'Aman')->count() }} · Menipis: {{ collect($baris)->where('Level', 'Menipis')->count() }} · Kritis: {{ collect($baris)->where('Level', 'Kritis')->count() }}</div>
            @elseif ($judulTabel === 'Laporan Banjir')
                <div class="ringkasan">{{ collect($baris)->groupBy('Status')->map(fn ($items, $status) => $status.': '.$items->count())->implode(' · ') }}</div>
            @elseif ($judulTabel === 'Penugasan Relawan')
                <div class="ringkasan">{{ collect($baris)->groupBy('Tahap')->map(fn ($items, $status) => $status.': '.$items->count())->implode(' · ') }}</div>
            @endif
            <table>
                <thead><tr>@foreach (array_keys($baris[0]) as $kolom)<th>{{ $kolom }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($baris as $item)<tr>@foreach ($item as $nilai)<td>{{ $nilai ?? '—' }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        @endif
    @endforeach
</body>
</html>

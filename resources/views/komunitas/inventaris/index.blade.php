@extends('layouts.komunitas')

@section('title', 'Inventaris')

@section('content')
<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <span class="kicker">LOGISTIK KOMUNITAS</span>
            <h2 class="mt-1 text-2xl font-extrabold text-slate-800">Inventaris</h2>
            <p class="muted mt-1">Kelola item, pantau stok, dan telusuri riwayat mutasi.</p>
        </div>
        <a class="btn btn-navy" href="{{ route('komunitas.inventaris.create') }}">
            <i data-lucide="plus"></i>Tambah item
        </a>
    </header>

    <div class="grid gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <section class="card flat min-w-0">
            @if ($inventaris->isEmpty())
                <div class="empty">
                    <i data-lucide="boxes" class="mx-auto mb-3 h-8 w-8"></i>
                    <p>Belum ada item inventaris.</p>
                    <a class="btn btn-teal btn-sm mt-4" href="{{ route('komunitas.inventaris.create') }}">Tambah inventaris pertama</a>
                </div>
            @else
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                        <tr>
                            <th>Barang</th>
                            <th>Stok</th>
                            <th>Level</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($inventaris as $item)
                            @php
                                $badge = match ($item->level_stok) {
                                    'kritis' => 'red',
                                    'menipis' => 'amber',
                                    default => 'teal',
                                };
                                $satuan = $item->satuan_tampilan;
                                $satuanPerluDiperbarui = $item->satuan_perlu_diperbarui;
                                $progress = $item->stok_minimum > 0
                                    ? min(100, (int) round($item->stok / $item->stok_minimum * 100))
                                    : ($item->stok > 0 ? 100 : 0);
                            @endphp
                            <tr>
                                <td>
                                    <a class="font-bold text-slate-800 hover:underline" href="{{ route('komunitas.inventaris.show', $item) }}">{{ $item->nama_barang }}</a>
                                    <div class="xs muted">{{ ucfirst($item->kategori) }} · {{ $satuan }}</div>
                                </td>
                                <td class="font-bold">
                                    {{ number_format($item->stok, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless
                                </td>
                                <td class="min-w-32">
                                    <div class="mb-1 flex justify-between text-xs text-slate-500">
                                        <span>{{ $progress }}%</span>
                                        <span>Min. {{ number_format($item->stok_minimum, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="Level stok {{ $item->nama_barang }}" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100">
                                        <div class="h-full rounded-full {{ $item->level_stok === 'kritis' ? 'bg-red-500' : ($item->level_stok === 'menipis' ? 'bg-amber-500' : 'bg-teal-500') }}" style="width: {{ $progress }}%"></div>
                                    </div>
                                </td>
                                <td><span class="tag {{ $badge }}">{{ ucfirst($item->level_stok) }}</span></td>
                                <td><a class="btn btn-ghost btn-sm" href="{{ route('komunitas.inventaris.show', $item) }}">Detail</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $inventaris->links() }}</div>
            @endif
        </section>

        <aside class="space-y-5">
            <section class="card flat">
                <h3 class="font-extrabold text-slate-800">Ringkasan stok</h3>
                <p class="muted mt-1 text-sm">Kondisi seluruh item inventaris komunitas.</p>
                <dl class="mt-4 divide-y divide-slate-100">
                    <div class="flex items-center justify-between py-3">
                        <dt class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-teal-500"></span>Aman</dt>
                        <dd class="font-extrabold text-slate-800">{{ $ringkasan['aman'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-3">
                        <dt class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>Menipis</dt>
                        <dd class="font-extrabold text-slate-800">{{ $ringkasan['menipis'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-3">
                        <dt class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-red-500"></span>Kritis</dt>
                        <dd class="font-extrabold text-slate-800">{{ $ringkasan['kritis'] }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card flat">
                <h3 class="font-extrabold text-slate-800">Perubahan stok</h3>
                <p class="muted mt-1 text-sm">Mutasi inventaris terbaru.</p>
                @if ($perubahanTerbaru->isEmpty())
                    <div class="empty mt-3">Belum ada perubahan stok. Catat mutasi masuk untuk memperbarui inventaris.</div>
                @else
                    <ul class="mt-3 divide-y divide-slate-100">
                        @foreach ($perubahanTerbaru as $mutasi)
                            <li class="flex items-start justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <a class="truncate font-bold text-slate-800 hover:underline" href="{{ route('komunitas.inventaris.show', $mutasi->inventaris) }}">{{ $mutasi->inventaris->nama_barang }}</a>
                                    <div class="xs muted mt-1">{{ ucfirst($mutasi->jenis) }} · {{ $mutasi->tanggal->format('d M Y') }}</div>
                                    <div class="xs muted truncate">{{ $mutasi->keterangan }}</div>
                                </div>
                                <span class="flex shrink-0 flex-col items-end font-bold {{ $mutasi->jenis === 'masuk' ? 'text-teal-700' : 'text-slate-700' }}">
                                    {{ $mutasi->jenis === 'masuk' ? '+' : '−' }}{{ number_format($mutasi->jumlah, 0, ',', '.') }}@unless ($mutasi->inventaris->satuan_perlu_diperbarui) {{ $mutasi->inventaris->satuan_tampilan }}@endunless
                                    @if ($mutasi->inventaris->satuan_perlu_diperbarui)
                                        <span class="text-xs font-semibold text-amber-700">Satuan perlu diperbarui</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush

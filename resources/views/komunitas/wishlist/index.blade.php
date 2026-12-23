@extends('layouts.komunitas')

@section('title', 'Wishlist & Realisasi')

@section('content')
<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <span class="kicker">F-07 WISHLIST &amp; DONASI</span>
            <h2 class="mt-1 text-2xl font-extrabold text-slate-800">Wishlist &amp; Realisasi Pembelian</h2>
            <p class="muted mt-1">Posting kebutuhan donasi komunitas, pantau dana masuk, dan catat realisasi pembelian beserta nota.</p>
        </div>
        @can('create', \App\Models\WishlistDonasi::class)
            <a class="btn btn-navy" href="{{ route('komunitas.wishlist.create') }}" dusk="tambah-wishlist">
                <i data-lucide="plus"></i>Posting wishlist
            </a>
        @endcan
    </header>

    <section class="card flat min-w-0">
        @if ($wishlist->isEmpty())
            <div class="empty">
                <i data-lucide="heart-handshake" class="mx-auto mb-3 h-8 w-8"></i>
                <p>Belum ada wishlist kebutuhan.</p>
                @can('create', \App\Models\WishlistDonasi::class)
                    <a class="btn btn-teal btn-sm mt-4" href="{{ route('komunitas.wishlist.create') }}">Posting wishlist pertama</a>
                @endcan
            </div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Item Kebutuhan</th>
                        <th>Target</th>
                        <th>Dana Terkumpul</th>
                        <th>Realisasi</th>
                        <th>Tenggat</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($wishlist as $item)
                        @php
                            $danaTerkumpul = (int) ($item->dana_terkumpul_sum ?? 0) + (int) ($item->alokasi_umum_sum ?? 0);
                            $danaTerpakai = (int) $item->realisasiPembelian->sum(fn ($r) => $r->jumlah * $r->harga_satuan);
                            $targetDana = $item->target_dana;
                            $persen = $targetDana > 0 ? min(100, (int) round(($danaTerkumpul / $targetDana) * 100)) : 0;
                            $statusTag = match ($item->status) {
                                'terpenuhi' => 'teal',
                                'ditutup' => 'navy',
                                default => 'amber',
                            };
                            $urgensiTag = match ($item->urgensi) {
                                'kritis' => 'red',
                                'mendesak' => 'amber',
                                default => 'teal',
                            };
                            $bisaHapus = (int) $item->transaksi_donasi_count === 0 && (int) $item->alokasi_donasi_count === 0 && (int) $item->realisasi_pembelian_count === 0;
                        @endphp
                        <tr>
                            <td>
                                <a class="font-bold text-slate-800 hover:underline" href="{{ route('komunitas.wishlist.show', $item) }}">{{ $item->nama_barang }}</a>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="tag {{ $urgensiTag }}">{{ ucfirst($item->urgensi) }}</span>
                                    <span class="xs muted">{{ ucfirst($item->kategori) }}</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap">
                                <div class="font-bold tabular-nums">{{ number_format($item->target_jumlah, 0, ',', '.') }} {{ $item->satuan }}</div>
                                <div class="xs muted tabular-nums">Target Rp {{ number_format($targetDana, 0, ',', '.') }}</div>
                            </td>
                            <td class="min-w-40">
                                <div class="flex justify-between text-xs font-bold text-slate-700">
                                    <span class="tabular-nums">Rp {{ number_format($danaTerkumpul, 0, ',', '.') }}</span>
                                    <span>{{ $persen }}%</span>
                                </div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-teal-500" style="width: {{ $persen }}%"></div>
                                </div>
                                <div class="xs muted mt-1">{{ (int) $item->donasi_berhasil_count }} donasi berhasil</div>
                            </td>
                            <td class="whitespace-nowrap">
                                <div class="font-bold tabular-nums text-slate-800">Rp {{ number_format($danaTerpakai, 0, ',', '.') }}</div>
                                <div class="xs muted">{{ (int) $item->realisasi_pembelian_count }} nota tercatat</div>
                            </td>
                            <td class="whitespace-nowrap">
                                {{ $item->tenggat ? $item->tenggat->translatedFormat('d M Y') : '-' }}
                            </td>
                            <td>
                                <span class="tag {{ $statusTag }}">{{ ucfirst($item->status) }}</span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1.5">
                                    <a class="btn btn-ghost btn-sm" href="{{ route('komunitas.wishlist.show', $item) }}">Detail</a>
                                    @if ($item->status !== 'ditutup')
                                        <form method="POST" action="{{ route('komunitas.wishlist.tutup', $item) }}" onsubmit="return confirm('Tutup wishlist ini?')">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-amber btn-sm" type="submit">Tutup</button>
                                        </form>
                                    @endif
                                    @if ($bisaHapus)
                                        <form method="POST" action="{{ route('komunitas.wishlist.destroy', $item) }}" onsubmit="return confirm('Hapus wishlist ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-red btn-sm" type="submit">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $wishlist->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush

@extends('layouts.admin')

@section('title', 'Donasi & Alokasi')
@section('topbar_title', 'Donasi & Alokasi')
@section('topbar_subtitle', 'Verifikasi status pembayaran Midtrans dan alokasikan donasi umum ke wishlist')

@section('content')
@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
@endphp
<div class="space-y-5">
    <div class="pg-h">
        <div>
            <span class="kicker">F-07 WISHLIST &amp; DONASI</span>
            <h2>Donasi &amp; Alokasi Dana</h2>
            <p class="muted">Donasi wishlist teralokasi otomatis saat webhook berhasil. Donasi umum dialokasikan Tim Startup ALIR maksimal sebesar nominalnya.</p>
        </div>
    </div>

    <div class="grid-alir g4">
        <div class="stat">
            <span class="ic" style="background:var(--teal-tint);color:var(--teal-ink)"><i data-lucide="badge-check"></i></span>
            <b class="tabular-nums">{{ $rp($ringkasan['berhasil']) }}</b>
            <span>Total donasi berhasil</span>
        </div>
        <div class="stat">
            <span class="ic" style="background:var(--water-tint);color:var(--water-deep)"><i data-lucide="wallet"></i></span>
            <b class="tabular-nums">{{ $rp($ringkasan['sisa_umum']) }}</b>
            <span>Donasi umum belum dialokasikan</span>
        </div>
        <div class="stat">
            <span class="ic" style="background:var(--coral-tint);color:var(--coral-dark)"><i data-lucide="clock"></i></span>
            <b>{{ $ringkasan['pending'] }}</b>
            <span>Menunggu pembayaran</span>
        </div>
        <div class="stat">
            <span class="ic" style="background:#fee2e2;color:#b91c1c"><i data-lucide="x-circle"></i></span>
            <b>{{ $ringkasan['gagal_kedaluwarsa'] }}</b>
            <span>Gagal / kedaluwarsa</span>
        </div>
    </div>

    @if ($webhookTidakValid->isNotEmpty())
        <section class="card flat border border-amber-200 bg-amber-50/50">
            <h3 class="mb-2 text-sm font-extrabold text-amber-900">Catatan notifikasi webhook tidak valid terbaru</h3>
            <ul class="space-y-1 text-xs text-amber-900">
                @foreach ($webhookTidakValid as $log)
                    <li><span class="mono">{{ $log->waktu?->translatedFormat('d M Y H:i') }}</span> — {{ $log->deskripsi }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card flat">
        <form method="GET" action="{{ route('admin.donasi.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <div class="field" style="min-width:180px">
                <label for="filter_status">Status pembayaran</label>
                <select id="filter_status" name="status" class="input">
                    <option value="">Semua status</option>
                    @foreach (['pending' => 'Menunggu Pembayaran', 'berhasil' => 'Berhasil', 'gagal' => 'Gagal', 'kedaluwarsa' => 'Kedaluwarsa'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(($filters['status'] ?? '') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field" style="min-width:180px">
                <label for="filter_jenis">Jenis donasi</label>
                <select id="filter_jenis" name="jenis" class="input">
                    <option value="">Semua jenis</option>
                    <option value="wishlist" @selected(($filters['jenis'] ?? '') === 'wishlist')>Wishlist</option>
                    <option value="umum" @selected(($filters['jenis'] ?? '') === 'umum')>Donasi Umum</option>
                </select>
            </div>
            <button type="submit" class="btn btn-navy btn-sm">Terapkan Filter</button>
            @if (filled($filters['status'] ?? null) || filled($filters['jenis'] ?? null))
                <a href="{{ route('admin.donasi.index') }}" class="btn btn-ghost btn-sm">Reset</a>
            @endif
        </form>

        @if ($transaksi->isEmpty())
            <div class="empty">Belum ada transaksi donasi yang tercatat.</div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Order ID &amp; Waktu</th>
                        <th>Donatur</th>
                        <th>Tujuan</th>
                        <th>Nominal</th>
                        <th>Status</th>
                        <th>Alokasi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($transaksi as $item)
                        @php
                            $statusTag = match ($item->status_pembayaran) {
                                'berhasil' => 'teal',
                                'gagal', 'kedaluwarsa' => 'red',
                                default => 'amber',
                            };
                            $statusLabel = match ($item->status_pembayaran) {
                                'berhasil' => 'Berhasil',
                                'gagal' => 'Gagal',
                                'kedaluwarsa' => 'Kedaluwarsa',
                                default => 'Menunggu Pembayaran',
                            };
                            $totalTeralokasi = (int) ($item->total_teralokasi_sum ?? 0);
                            $sisaAlokasi = max(0, (int) $item->nominal - $totalTeralokasi);
                            $isUmum = $item->wishlist_donasi_id === null;
                        @endphp
                        <tr>
                            <td>
                                <div class="mono font-bold text-slate-800">{{ $item->order_id }}</div>
                                <div class="xs muted">{{ ($item->waktu_bayar ?? $item->created_at)?->translatedFormat('d M Y, H:i') }}</div>
                                @if ($item->metode_pembayaran)
                                    <div class="xs muted">Metode: {{ $item->metode_pembayaran }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="font-semibold text-slate-800">{{ $item->namaTampil() }}</div>
                            </td>
                            <td>
                                @if ($item->wishlistDonasi)
                                    <span class="tag teal">Wishlist</span>
                                    <div class="mt-1 font-semibold text-slate-800">{{ $item->wishlistDonasi->nama_barang }}</div>
                                    <div class="xs muted">{{ $item->wishlistDonasi->komunitasRelawan?->nama }}</div>
                                @else
                                    <span class="tag navy">Donasi Umum</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap font-bold tabular-nums">{{ $rp($item->nominal) }}</td>
                            <td><span class="tag {{ $statusTag }}">{{ $statusLabel }}</span></td>
                            <td class="min-w-72">
                                @if (! $isUmum)
                                    @if ($item->status_pembayaran === 'berhasil')
                                        <span class="tag teal">Teralokasi otomatis</span>
                                    @else
                                        <span class="xs muted">Menunggu pembayaran berhasil</span>
                                    @endif
                                @else
                                    @if ($item->alokasiDonasi->isNotEmpty())
                                        <ul class="mb-2 space-y-1 text-xs">
                                            @foreach ($item->alokasiDonasi as $al)
                                                <li>
                                                    <b>{{ $rp($al->nominal) }}</b> → {{ $al->wishlistDonasi?->nama_barang ?? '-' }}
                                                    @if ($al->catatan) <span class="muted">({{ $al->catatan }})</span> @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    @if ($item->status_pembayaran === 'berhasil' && $sisaAlokasi > 0)
                                        <form method="POST" action="{{ route('admin.donasi.alokasi', $item) }}" class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                                            @csrf
                                            <div class="xs font-bold text-slate-700">Sisa dapat dialokasikan: {{ $rp($sisaAlokasi) }}</div>
                                            <select name="wishlist_donasi_id" class="input text-xs" required>
                                                <option value="">-- Pilih wishlist tujuan --</option>
                                                @foreach ($wishlistTujuan as $wl)
                                                    <option value="{{ $wl->id }}">{{ $wl->nama_barang }} ({{ $wl->komunitasRelawan?->nama }})</option>
                                                @endforeach
                                            </select>
                                            <div class="flex gap-2">
                                                <input type="number" name="nominal" min="1" max="{{ $sisaAlokasi }}" value="{{ $sisaAlokasi }}" class="input text-xs" required aria-label="Nominal alokasi">
                                                <button type="submit" class="btn btn-teal btn-sm whitespace-nowrap" dusk="alokasi-btn-{{ $item->id }}">Alokasikan</button>
                                            </div>
                                            <input type="text" name="catatan" maxlength="255" placeholder="Catatan alokasi (opsional)" class="input text-xs">
                                        </form>
                                    @elseif ($item->status_pembayaran === 'berhasil')
                                        <span class="tag teal">Sudah dialokasikan penuh</span>
                                    @else
                                        <span class="xs muted">Menunggu pembayaran berhasil</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $transaksi->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush

@extends('layouts.komunitas')

@section('title', 'Detail Wishlist & Realisasi')

@section('content')
@php
    $statusTag = match ($wishlist->status) {
        'terpenuhi' => 'teal',
        'ditutup' => 'navy',
        default => 'amber',
    };
    $urgensiTag = match ($wishlist->urgensi) {
        'kritis' => 'red',
        'mendesak' => 'amber',
        default => 'teal',
    };
    $targetDana = $wishlist->target_dana;
    $persen = $targetDana > 0 ? min(100, (int) round(($danaTerkumpul / $targetDana) * 100)) : 0;
    $bisaHapus = (int) $wishlist->transaksi_donasi_count === 0 && (int) $wishlist->alokasi_donasi_count === 0 && (int) $wishlist->realisasi_pembelian_count === 0;
@endphp
<div class="space-y-5">
    <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('komunitas.wishlist.index') }}" class="inline-flex items-center gap-2 text-sm font-bold text-teal-700">
                <span aria-hidden="true">←</span> Wishlist &amp; Realisasi
            </a>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span class="tag {{ $statusTag }}">Status: {{ ucfirst($wishlist->status) }}</span>
                <span class="tag {{ $urgensiTag }}">Urgensi: {{ ucfirst($wishlist->urgensi) }}</span>
                <span class="tag">{{ ucfirst($wishlist->kategori) }}</span>
            </div>
            <h2 class="mt-2 break-words text-2xl font-extrabold text-slate-800 sm:text-3xl">{{ $wishlist->nama_barang }}</h2>
            <p class="muted mt-1">
                Target {{ number_format($wishlist->target_jumlah, 0, ',', '.') }} {{ $wishlist->satuan }}
                &middot; Rp {{ number_format($wishlist->harga_satuan, 0, ',', '.') }}/{{ $wishlist->satuan }}
                &middot; Tenggat {{ $wishlist->tenggat ? $wishlist->tenggat->translatedFormat('d M Y') : '-' }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($wishlist->status !== 'ditutup')
                <a class="btn btn-ghost btn-sm" href="{{ route('komunitas.wishlist.edit', $wishlist) }}">Ubah Wishlist</a>
                <form method="POST" action="{{ route('komunitas.wishlist.tutup', $wishlist) }}" onsubmit="return confirm('Tutup wishlist ini? Donasi baru tidak akan dibuka lagi.')">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-amber btn-sm" type="submit" dusk="tutup-wishlist">Tutup Wishlist</button>
                </form>
            @endif
            @if ($bisaHapus)
                <form method="POST" action="{{ route('komunitas.wishlist.destroy', $wishlist) }}" onsubmit="return confirm('Hapus wishlist ini?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-red btn-sm" type="submit" dusk="hapus-wishlist">Hapus Wishlist</button>
                </form>
            @else
                <span class="tag" title="Wishlist yang sudah memiliki donasi atau realisasi hanya bisa ditutup">Tidak dapat dihapus (sudah ada donasi/realisasi)</span>
            @endif
        </div>
    </header>

    <div class="grid-alir g3">
        <div class="stat">
            <span class="ic" style="background:var(--water-tint);color:var(--water-deep)"><i data-lucide="target"></i></span>
            <b class="tabular-nums">Rp {{ number_format($targetDana, 0, ',', '.') }}</b>
            <span>Target dana ({{ $persen }}% tercapai)</span>
        </div>
        <div class="stat">
            <span class="ic" style="background:var(--teal-tint);color:var(--teal-ink)"><i data-lucide="wallet"></i></span>
            <b class="tabular-nums">Rp {{ number_format($danaTerkumpul, 0, ',', '.') }}</b>
            <span>Dana terkumpul ({{ $wishlist->donasiBerhasil->count() }} donasi berhasil)</span>
        </div>
        <div class="stat">
            <span class="ic" style="background:var(--coral-tint);color:var(--coral-dark)"><i data-lucide="receipt"></i></span>
            <b class="tabular-nums">Rp {{ number_format($sisaDana, 0, ',', '.') }}</b>
            <span>Sisa dana siap dibelanjakan (terpakai Rp {{ number_format($danaTerpakai, 0, ',', '.') }})</span>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.4fr)]">
        <section class="card flat space-y-4">
            <div>
                <h3 class="font-extrabold text-slate-800">Catat realisasi pembelian</h3>
                <p class="muted mt-1 text-sm">Lampirkan foto nota atau foto barang. Total pembelian tidak boleh melebihi sisa dana terkumpul (<strong>Rp {{ number_format($sisaDana, 0, ',', '.') }}</strong>).</p>
            </div>

            @error('realisasi')
                <div class="err-msg" role="alert">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('komunitas.wishlist.realisasi.store', $wishlist) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="field">
                    <label for="realisasi_nama_barang">Nama barang dibeli <span class="text-red-600">*</span></label>
                    <input id="realisasi_nama_barang" name="nama_barang" type="text" maxlength="255" required
                        class="input {{ $errors->has('nama_barang') ? 'err' : '' }}"
                        value="{{ old('nama_barang', $wishlist->nama_barang) }}"
                        placeholder="Mis. Beras Medium 5 kg">
                    @error('nama_barang')<div class="err-msg">{{ $message }}</div>@enderror
                </div>

                <div class="grid-alir g2">
                    <div class="field">
                        <label for="realisasi_jumlah">Jumlah <span class="text-red-600">*</span></label>
                        <input id="realisasi_jumlah" name="jumlah" type="number" min="1" max="4294967295" step="1" required
                            class="input {{ $errors->has('jumlah') ? 'err' : '' }}"
                            value="{{ old('jumlah', 1) }}">
                        @error('jumlah')<div class="err-msg">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="realisasi_harga_satuan">Harga satuan (Rp) <span class="text-red-600">*</span></label>
                        <input id="realisasi_harga_satuan" name="harga_satuan" type="number" min="1" max="1000000000" step="1" required
                            class="input {{ $errors->has('harga_satuan') ? 'err' : '' }}"
                            value="{{ old('harga_satuan', $wishlist->harga_satuan) }}">
                        @error('harga_satuan')<div class="err-msg">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-700">
                    Total pembelian ini: <strong id="preview-realisasi-total" class="text-slate-900">Rp 0</strong>
                </div>

                <div class="grid-alir g2">
                    <div class="field">
                        <label for="realisasi_tanggal">Tanggal pembelian <span class="text-red-600">*</span></label>
                        <input id="realisasi_tanggal" name="tanggal" type="date" required
                            class="input {{ $errors->has('tanggal') ? 'err' : '' }}"
                            value="{{ old('tanggal', now()->toDateString()) }}">
                        @error('tanggal')<div class="err-msg">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="realisasi_vendor">Toko / Vendor (opsional)</label>
                        <input id="realisasi_vendor" name="vendor" type="text" maxlength="255"
                            class="input {{ $errors->has('vendor') ? 'err' : '' }}"
                            value="{{ old('vendor') }}" placeholder="Mis. Toko Sembako Jaya">
                        @error('vendor')<div class="err-msg">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="field">
                    <label for="realisasi_nomor_invoice">Nomor nota / invoice (opsional)</label>
                    <input id="realisasi_nomor_invoice" name="nomor_invoice" type="text" maxlength="100"
                        class="input {{ $errors->has('nomor_invoice') ? 'err' : '' }}"
                        value="{{ old('nomor_invoice') }}" placeholder="Mis. INV-2026-001">
                    @error('nomor_invoice')<div class="err-msg">{{ $message }}</div>@enderror
                </div>

                <div class="field">
                    <label for="foto_nota">Foto nota atau barang <span class="text-red-600">*</span></label>
                    <input id="foto_nota" name="foto_nota" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required
                        class="input {{ $errors->has('foto_nota') ? 'err' : '' }}">
                    <p class="muted text-sm">Wajib JPG atau PNG maks {{ $fotoMb }} MB.</p>
                    @error('foto_nota')<div class="err-msg">{{ $message }}</div>@enderror
                </div>

                <button class="btn btn-teal w-full" type="submit" dusk="simpan-realisasi">
                    <i data-lucide="check-circle"></i>Simpan realisasi pembelian
                </button>
            </form>
        </section>

        <div class="space-y-5 min-w-0">
            @if ($wishlist->gambar_path)
                <section class="card flat">
                    <h3 class="mb-3 font-extrabold text-slate-800">Foto item kebutuhan</h3>
                    <img src="{{ route('komunitas.wishlist.gambar', $wishlist) }}" alt="Foto {{ $wishlist->nama_barang }}" class="max-h-56 w-full rounded-xl border border-slate-200 object-cover">
                </section>
            @endif

            <section class="card flat min-w-0">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-extrabold text-slate-800">Riwayat realisasi pembelian</h3>
                        <p class="muted text-sm">Nota dan bukti pembelian terdokumentasi.</p>
                    </div>
                    <span class="tag navy">{{ $wishlist->realisasiPembelian->count() }} catatan</span>
                </div>

                @if ($wishlist->realisasiPembelian->isEmpty())
                    <div class="empty">Belum ada realisasi pembelian tercatat untuk wishlist ini.</div>
                @else
                    <div class="tbl-wrap">
                        <table class="tbl">
                            <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Barang</th>
                                <th>Jumlah &times; Harga</th>
                                <th>Total</th>
                                <th>Nota</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($wishlist->realisasiPembelian as $realisasi)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $realisasi->tanggal->translatedFormat('d M Y') }}</td>
                                    <td>
                                        <div class="font-bold text-slate-800">{{ $realisasi->nama_barang }}</div>
                                        @if ($realisasi->vendor || $realisasi->nomor_invoice)
                                            <div class="xs muted">
                                                {{ $realisasi->vendor ?: 'Vendor tidak diisi' }}
                                                @if ($realisasi->nomor_invoice) &middot; {{ $realisasi->nomor_invoice }} @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap tabular-nums">
                                        {{ number_format($realisasi->jumlah, 0, ',', '.') }} &times; Rp {{ number_format($realisasi->harga_satuan, 0, ',', '.') }}
                                    </td>
                                    <td class="whitespace-nowrap font-bold tabular-nums">
                                        Rp {{ number_format($realisasi->total, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        @if ($realisasi->foto_nota_path)
                                            <a href="{{ route('komunitas.wishlist.realisasi.nota', [$wishlist, $realisasi]) }}" target="_blank" class="btn btn-ghost btn-sm">
                                                <i data-lucide="image"></i>Lihat nota
                                            </a>
                                        @else
                                            <span class="xs muted">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card flat min-w-0">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-extrabold text-slate-800">Donasi masuk (berhasil)</h3>
                        <p class="muted text-sm">Daftar donasi yang sudah terkonfirmasi berhasil.</p>
                    </div>
                    <span class="tag teal">{{ $wishlist->donasiBerhasil->count() }} donatur</span>
                </div>

                @if ($wishlist->donasiBerhasil->isEmpty())
                    <div class="empty">Belum ada donasi berhasil untuk wishlist ini.</div>
                @else
                    <div class="tbl-wrap">
                        <table class="tbl">
                            <thead>
                            <tr>
                                <th>Donatur</th>
                                <th>Nominal</th>
                                <th>Waktu</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($wishlist->donasiBerhasil as $donasi)
                                <tr>
                                    <td class="font-semibold text-slate-800">{{ $donasi->namaTampil() }}</td>
                                    <td class="whitespace-nowrap font-bold tabular-nums">Rp {{ number_format($donasi->nominal, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-sm muted">{{ $donasi->waktu_bayar?->translatedFormat('d M Y, H.i') ?? '-' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    if (window.lucide) window.lucide.createIcons();
    const jEl = document.getElementById('realisasi_jumlah');
    const hEl = document.getElementById('realisasi_harga_satuan');
    const outEl = document.getElementById('preview-realisasi-total');
    if (!jEl || !hEl || !outEl) return;

    const hitung = () => {
        const j = Math.max(0, parseInt(jEl.value || '0', 10));
        const h = Math.max(0, parseInt(hEl.value || '0', 10));
        outEl.textContent = 'Rp ' + (j * h).toLocaleString('id-ID');
    };

    jEl.addEventListener('input', hitung);
    hEl.addEventListener('input', hitung);
    hitung();
})();
</script>
@endpush

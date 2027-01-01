@extends('layouts.admin')

@section('title', 'Tinjau Permintaan Logistik')
@section('topbar_title', 'Tinjau Permintaan')
@section('topbar_subtitle', 'Permintaan dan keputusan logistik')

@section('content')
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <a href="{{ route('admin.permintaan-logistik.index') }}" class="text-sm font-bold text-teal-700">← Kembali ke daftar</a>
            <h2 class="mt-4 text-3xl font-extrabold text-slate-800">Permintaan {{ $permintaan->kode_permintaan }}</h2>
            <p class="muted mt-2 text-base">Dibuat {{ $permintaan->created_at->translatedFormat('d M Y, H:i') }}</p>
        </div>
        <span class="permintaan-status-badge" data-status="{{ $permintaan->status }}">{{ ucwords(str_replace('_', ' ', $permintaan->status)) }}</span>
    </header>
    @if (session('success'))
        <div class="flash ok text-base">{{ session('success') }}</div>
    @endif
    @error('permintaan')<div class="flash err text-base">{{ $message }}</div>@enderror
    @if ($permintaan->status === 'draft')
        <div class="flash info text-base">Permintaan ini berstatus Draft dan tidak berada dalam antrean peninjauan.</div>
    @endif

    <section class="card flat">
        <h3 class="mb-5 text-xl font-extrabold text-slate-800">Informasi permintaan</h3>
        <dl class="logistics-details">
            <dt class="muted">Komunitas</dt><dd class="font-semibold">{{ $permintaan->komunitasRelawan->nama }} · {{ $permintaan->komunitasRelawan->wilayah->nama_kelurahan ?? '-' }}</dd>
            <dt class="muted">Titik laporan</dt><dd class="font-semibold">{{ $permintaan->penugasan->laporanBanjir->alamat_singkat }} · {{ $permintaan->penugasan->laporanBanjir->wilayah->nama_kelurahan ?? '-' }}</dd>
            <dt class="muted">Kode laporan</dt><dd class="font-semibold">{{ $permintaan->penugasan->laporanBanjir->kode_pelacakan }}</dd>
            <dt class="muted">Tanggal pengajuan</dt><dd class="font-semibold">{{ ($permintaan->diajukan_pada ?? $permintaan->created_at)->translatedFormat('d M Y, H:i') }}</dd>
            <dt class="muted">Keterangan</dt><dd>{{ $permintaan->keterangan ?: '—' }}</dd>
            @if ($permintaan->status === 'ditolak')
                <dt class="muted">Alasan penolakan</dt><dd class="font-semibold text-red-700">{{ $permintaan->alasan }}</dd>
            @endif
        </dl>
    </section>

    <section class="card flat">
        <h3 class="mb-5 text-xl font-extrabold text-slate-800">Barang dan ketersediaan</h3>
        <div class="tbl-wrap">
            <table class="tbl logistics-table min-w-[760px]">
                <thead><tr><th>Nama barang</th><th>Jumlah diminta</th><th>Satuan</th><th>Stok tersedia</th><th>Minimum stok</th><th>Status stok</th><th>Jumlah disetujui</th><th>Aksi</th></tr></thead>
                <tbody>
                @foreach ($permintaan->detail as $detail)
                    @php
                        $satuan = $detail->inventaris->satuan_tampilan;
                        $satuanPerluDiperbarui = $detail->inventaris->satuan_perlu_diperbarui;
                        $statusBadge = match ($detail->inventaris->level_stok) {
                            'kritis' => 'red',
                            'menipis' => 'amber',
                            default => 'teal',
                        };
                    @endphp
                    <tr>
                        <td>{{ $detail->inventaris->nama_barang }}</td>
                        <td>{{ number_format($detail->jumlah_diminta, 0, ',', '.') }}</td>
                        <td>{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $satuan }}</td>
                        <td>{{ number_format($detail->inventaris->stok, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->inventaris->stok_minimum, 0, ',', '.') }}</td>
                        <td><span class="tag {{ $statusBadge }}">{{ ucfirst($detail->inventaris->level_stok) }}</span></td>
                        <td>{{ $detail->jumlah_disetujui === null ? '—' : number_format($detail->jumlah_disetujui, 0, ',', '.') }}</td>
                        <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.inventaris.show', $detail->inventaris) }}">Detail</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="card flat">
        <h3 class="mb-4 text-xl font-extrabold text-slate-800">Riwayat mutasi relevan</h3>
        @if ($mutasiRelevan->isEmpty())
            <div class="empty rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-6">Belum ada riwayat mutasi untuk barang dalam permintaan ini.</div>
        @else
            <div class="tbl-wrap">
                <table class="tbl logistics-table min-w-[680px]">
                    <thead><tr><th>Tanggal</th><th>Barang</th><th>Jenis</th><th>Jumlah</th><th>Sumber / tujuan</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($mutasiRelevan as $mutasi)
                        <tr>
                            <td class="whitespace-nowrap">{{ $mutasi->tanggal->translatedFormat('d M Y, H:i') }}</td>
                            <td>{{ $mutasi->inventaris->nama_barang }}</td>
                            <td><span class="tag {{ $mutasi->jenis === 'masuk' ? 'teal' : 'navy' }}">{{ ucfirst($mutasi->jenis) }}</span></td>
                            <td class="whitespace-nowrap font-bold">{{ number_format($mutasi->jumlah, 0, ',', '.') }}@unless ($mutasi->inventaris->satuan_perlu_diperbarui) {{ $mutasi->inventaris->satuan_tampilan }}@endunless</td>
                            <td>{{ $mutasi->keterangan ?: '-' }}</td>
                            <td>
                                @php
                                    $statusMutasiBadge = match ($mutasi->status_konfirmasi) {
                                        'dikonfirmasi' => 'teal',
                                        'ditolak' => 'red',
                                        default => 'amber',
                                    };
                                @endphp
                                <span class="tag {{ $statusMutasiBadge }}">{{ ucwords(str_replace('_', ' ', $mutasi->status_konfirmasi)) }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($permintaan->status === 'diajukan')
        <section class="card flat">
            <h3 class="mb-2 text-xl font-extrabold text-slate-800">Setujui seluruh permintaan</h3>
            <p class="muted mb-5 text-base">Semua jumlah yang diminta akan disetujui. Persetujuan tidak mengurangi stok; stok diperiksa kembali saat distribusi.</p>
            <form method="POST" action="{{ route('admin.permintaan-logistik.approve', $permintaan) }}">
                @csrf
                <input type="hidden" name="keputusan" value="penuh">
                <button class="btn btn-teal btn-lg" type="submit" onclick="return confirm('Setujui seluruh barang sesuai jumlah yang diminta?')">Setujui Penuh</button>
            </form>
        </section>

        <section class="card flat">
            <h3 class="mb-2 text-xl font-extrabold text-slate-800">Setujui sebagian</h3>
            <p class="muted mb-5 text-base">Atur jumlah setiap barang. Isi 0 untuk barang yang tidak disetujui. Minimal satu jumlah harus lebih dari 0.</p>
            <form method="POST" action="{{ route('admin.permintaan-logistik.approve', $permintaan) }}" class="space-y-4" id="partial-approval-form">
                @csrf
                <input type="hidden" name="keputusan" value="sebagian">
                <div class="tbl-wrap">
                    <table class="tbl logistics-table min-w-[760px]">
                        <thead><tr><th>Barang</th><th>Diminta</th><th>Satuan</th><th>Stok tersedia</th><th>Jumlah disetujui</th></tr></thead>
                        <tbody>
                        @foreach ($permintaan->detail as $detail)
                            @php
                                $satuan = $detail->inventaris->satuan_tampilan;
                                $satuanPerluDiperbarui = $detail->inventaris->satuan_perlu_diperbarui;
                            @endphp
                            <tr>
                                <td>{{ $detail->inventaris->nama_barang }}</td>
                                <td>{{ number_format($detail->jumlah_diminta, 0, ',', '.') }}</td>
                                <td>{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $satuan }}</td>
                                <td>{{ number_format($detail->inventaris->stok, 0, ',', '.') }}</td>
                                <td>
                                    <input name="jumlah_disetujui[{{ $detail->id }}]" type="number" class="input min-w-28 logistics-input approval-quantity" min="0" max="{{ $detail->jumlah_diminta }}" step="1" required value="{{ old("jumlah_disetujui.{$detail->id}", $detail->jumlah_diminta) }}" data-name="{{ $detail->inventaris->nama_barang }}" data-unit="{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $satuan }}">
                                    @error("jumlah_disetujui.{$detail->id}")<div class="err-msg">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @error('jumlah_disetujui')<div class="err-msg">{{ $message }}</div>@enderror
                @error('permintaan')<div class="err-msg">{{ $message }}</div>@enderror
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                    <h4 class="font-bold text-slate-800">Ringkasan persetujuan</h4>
                    <ul id="approval-summary" class="mt-3 list-disc space-y-1 pl-5 text-base" aria-live="polite"></ul>
                </div>
                <div class="flex justify-end">
                    <button class="btn btn-teal btn-lg" type="submit">Simpan Persetujuan Sebagian</button>
                </div>
            </form>
        </section>

        <section class="card flat">
            <h3 class="mb-4 text-xl font-extrabold text-slate-800">Tolak permintaan</h3>
            <form method="POST" action="{{ route('admin.permintaan-logistik.reject', $permintaan) }}" class="space-y-4">
                @csrf
                <div class="field">
                    <label for="alasan">Alasan penolakan <span class="text-red-600">*</span></label>
                    <textarea id="alasan" name="alasan" class="input" rows="3" maxlength="2000" required>{{ old('alasan') }}</textarea>
                    @error('alasan')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
                <div class="flex justify-end">
                    <button class="btn btn-red btn-lg" type="submit" onclick="return confirm('Tolak permintaan logistik ini?')">Tolak Permintaan</button>
                </div>
            </form>
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('partial-approval-form');
    const summary = document.getElementById('approval-summary');
    if (!form || !summary) return;

    const updateSummary = () => {
        summary.replaceChildren();
        const approved = [...form.querySelectorAll('.approval-quantity')]
            .filter((input) => Number(input.value) > 0);
        if (approved.length === 0) {
            const empty = document.createElement('li');
            empty.textContent = 'Belum ada barang yang disetujui.';
            summary.append(empty);
            return;
        }
        approved.forEach((input) => {
            const item = document.createElement('li');
            item.textContent = `${input.dataset.name}: ${input.value} ${input.dataset.unit}`;
            summary.append(item);
        });
    };

    form.addEventListener('input', updateSummary);
    updateSummary();
})();
</script>
@endpush

@push('styles')
<style>
    .logistics-details{display:grid;grid-template-columns:minmax(180px,260px) minmax(0,1fr);column-gap:28px;row-gap:18px;font-size:16px}
    .logistics-details dt{color:var(--s-500);font-weight:700}
    .logistics-details dd{margin:0;overflow-wrap:anywhere}
    @media(max-width:700px){.logistics-details{grid-template-columns:1fr;row-gap:6px}.logistics-details dd{margin-bottom:14px}}
</style>
@endpush

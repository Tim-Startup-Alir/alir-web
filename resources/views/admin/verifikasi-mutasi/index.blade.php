@extends('layouts.admin')

@section('title', 'Verifikasi Mutasi Stok')
@section('topbar_title', 'Verifikasi Mutasi Stok')
@section('topbar_subtitle', 'Konfirmasi pergerakan stok komunitas')

@section('content')
<div class="space-y-5">
    <header>
        <h2 class="text-2xl font-extrabold text-slate-800">Verifikasi Mutasi Stok</h2>
        <p class="muted mt-1">{{ $tab === 'riwayat' ? 'Telusuri mutasi yang telah dikonfirmasi atau ditolak.' : 'Periksa pencatatan mutasi seluruh komunitas sebelum memengaruhi stok aktual.' }}</p>
    </header>

    @include('admin.inventaris._tabs')

    <section class="card flat">
        <form method="GET" action="{{ route('admin.verifikasi-mutasi.index') }}" class="grid gap-3 md:grid-cols-3">
            <div class="field">
                <label for="komunitas">Komunitas</label>
                <select id="komunitas" name="komunitas" class="input">
                    <option value="">Semua komunitas</option>
                    @foreach ($komunitas as $itemKomunitas)
                        <option value="{{ $itemKomunitas->id }}" @selected((string) request('komunitas') === (string) $itemKomunitas->id)>
                            {{ $itemKomunitas->nama }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="jenis">Jenis mutasi</label>
                <select id="jenis" name="jenis" class="input">
                    <option value="">Semua jenis</option>
                    <option value="masuk" @selected(request('jenis') === 'masuk')>Masuk</option>
                    <option value="keluar" @selected(request('jenis') === 'keluar')>Keluar</option>
                </select>
            </div>
            <div class="field">
                <label for="status">Status konfirmasi</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    @foreach (['menunggu' => 'Menunggu Konfirmasi', 'dikonfirmasi' => 'Dikonfirmasi', 'ditolak' => 'Ditolak'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button class="btn btn-navy" type="submit">Filter</button>
                @if (request()->hasAny(['komunitas', 'jenis', 'status']))
                    <a class="btn btn-ghost" href="{{ route('admin.verifikasi-mutasi.index') }}">Reset</a>
                @endif
            </div>
        </form>
    </section>

    <section class="card flat min-w-0">
        @if ($mutasi->isEmpty())
            <div class="empty rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8">Tidak ada pencatatan mutasi.</div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>ID Mutasi</th>
                        <th>Komunitas</th>
                        <th>Nama Barang</th>
                        <th>Jenis Mutasi</th>
                        <th>Jumlah</th>
                        <th>Sumber / Tujuan</th>
                        <th>Tanggal Pencatatan</th>
                        <th>Status Konfirmasi</th>
                        <th>Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($mutasi as $item)
                        @php
                            $statusBadge = match ($item->status_konfirmasi) {
                                'dikonfirmasi' => 'teal',
                                'ditolak' => 'red',
                                default => 'amber',
                            };
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap">MUT-{{ str_pad((string) $item->id, 5, '0', STR_PAD_LEFT) }}</td>
                            <td>{{ $item->inventaris->komunitasRelawan->nama }}</td>
                            <td class="font-bold text-slate-800">{{ $item->inventaris->nama_barang }}</td>
                            <td><span class="tag {{ $item->jenis === 'masuk' ? 'teal' : 'navy' }}">{{ ucfirst($item->jenis) }}</span></td>
                            <td class="whitespace-nowrap font-bold tabular-nums">{{ number_format($item->jumlah, 0, ',', '.') }}</td>
                            <td class="min-w-40 break-words">{{ $item->keterangan ?: '-' }}</td>
                            <td class="whitespace-nowrap">{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td><span class="tag {{ $statusBadge }}">{{ ucwords(str_replace('_', ' ', $item->status_konfirmasi)) }}</span></td>
                            <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.verifikasi-mutasi.show', $item) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $mutasi->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('styles')
<style>
    .inventory-tabs{display:flex;gap:6px;overflow-x:auto;border-bottom:1px solid #e2e8f0;margin-bottom:4px}
    .inventory-tabs a{white-space:nowrap;padding:11px 14px;border-bottom:3px solid transparent;color:#64748b;font-size:14px;font-weight:800;text-decoration:none}
    .inventory-tabs a.active{color:#0f766e;border-bottom-color:#0f766e}
    .inventory-tabs a:hover{color:#0f766e}
</style>
@endpush

@extends('layouts.admin')

@section('title', 'Pemantauan Inventaris')
@section('topbar_title', 'Pemantauan Inventaris')
@section('topbar_subtitle', 'Kondisi inventaris seluruh komunitas relawan')

@section('content')
<div class="space-y-5">
    <header>
        <h2 class="text-2xl font-extrabold text-slate-800">Daftar Inventaris</h2>
        <p class="muted mt-1">Pantau kondisi stok seluruh komunitas dan telusuri inventaris yang tersedia.</p>
    </header>

    @include('admin.inventaris._tabs')

    <section class="grid gap-4 md:grid-cols-3" aria-label="Ringkasan inventaris">
        <article class="inventory-summary-card">
            <div class="min-w-0">
                <h3>Total Jenis Barang</h3>
                <div class="inventory-summary-number text-slate-800">{{ number_format($ringkasan['total_jenis'], 0, ',', '.') }}</div>
                <p>Jenis barang terdaftar</p>
            </div>
            <div class="inventory-summary-icon bg-sky-50 text-sky-700">
                <i data-lucide="boxes"></i>
            </div>
        </article>
        <article class="inventory-summary-card">
            <div class="min-w-0">
                <h3>Status Menipis</h3>
                <div class="inventory-summary-number text-amber-700">{{ number_format($ringkasan['menipis'], 0, ',', '.') }}</div>
                <p>Barang dengan stok yang perlu diperhatikan</p>
            </div>
            <div class="inventory-summary-icon bg-amber-50 text-amber-700">
                <i data-lucide="alert-triangle"></i>
            </div>
        </article>
        <article class="inventory-summary-card">
            <div class="min-w-0">
                <h3>Status Kritis / Habis</h3>
                <div class="inventory-summary-number text-red-700">{{ number_format($ringkasan['kritis'], 0, ',', '.') }}</div>
                <p>Barang yang membutuhkan tindak lanjut</p>
            </div>
            <div class="inventory-summary-icon bg-red-50 text-red-700">
                <i data-lucide="alert-circle"></i>
            </div>
        </article>
    </section>

    <section class="card flat min-w-0">
        <form method="GET" action="{{ route('admin.inventaris.index') }}" class="mb-5 grid gap-3 md:grid-cols-[minmax(180px,1fr)_minmax(180px,220px)_minmax(150px,180px)_auto]">
            <div class="field">
                <label for="q">Cari nama barang</label>
                <input id="q" name="q" type="search" class="input" value="{{ request('q') }}" placeholder="Masukkan nama barang">
            </div>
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
                <label for="status">Status stok</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    @foreach (['aman' => 'Aman', 'menipis' => 'Menipis', 'kritis' => 'Kritis'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button class="btn btn-navy" type="submit"><i data-lucide="search"></i>Cari</button>
                @if (request()->hasAny(['q', 'komunitas', 'status']))
                    <a class="btn btn-ghost" href="{{ route('admin.inventaris.index') }}">Reset</a>
                @endif
            </div>
        </form>

        @if ($inventaris->isEmpty())
            <div class="empty rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8">
                Tidak ada inventaris yang sesuai dengan filter.
            </div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Barang</th>
                        <th>Komunitas</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Satuan</th>
                        <th>Minimum Stok</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($inventaris as $item)
                        @php
                            $satuanPerluDiperbarui = $item->satuan_perlu_diperbarui;
                            $badge = match ($item->level_stok) {
                                'kritis' => 'red',
                                'menipis' => 'amber',
                                default => 'teal',
                            };
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap">INV-{{ str_pad((string) $item->id, 5, '0', STR_PAD_LEFT) }}</td>
                            <td class="font-bold text-slate-800">{{ $item->nama_barang }}</td>
                            <td>{{ $item->komunitasRelawan->nama }}</td>
                            <td>{{ ucfirst($item->kategori) }}</td>
                            <td class="whitespace-nowrap font-bold tabular-nums">{{ number_format($item->stok, 0, ',', '.') }}</td>
                            <td>{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $item->satuan_tampilan }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ number_format($item->stok_minimum, 0, ',', '.') }}</td>
                            <td><span class="tag {{ $badge }}">{{ ucfirst($item->level_stok) }}</span></td>
                            <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.inventaris.show', $item) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $inventaris->links() }}</div>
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
    .inventory-summary-card{min-height:128px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px}
    .inventory-summary-card h3{margin:0;color:#64748b;font-size:14px;font-weight:800}
    .inventory-summary-card p{margin:6px 0 0;color:#94a3b8;font-size:13px;line-height:1.45}
    .inventory-summary-number{margin-top:7px;font-size:32px;line-height:1;font-weight:800;font-variant-numeric:tabular-nums}
    .inventory-summary-icon{width:44px;height:44px;flex:none;display:grid;place-items:center;border-radius:12px}
    .inventory-summary-icon svg{width:22px;height:22px;stroke-width:2}
    @media(max-width:767px){.inventory-summary-card{min-height:116px}.inventory-summary-number{font-size:28px}}
</style>
@endpush

@extends('layouts.komunitas')

@section('title', $permintaan ? 'Ubah Draft Permintaan Logistik' : 'Buat Permintaan Logistik')

@section('content')
@php
    $isEditing = $permintaan !== null;
    $savedItems = $isEditing
        ? $permintaan->detail->map(fn ($detail) => [
            'inventaris_id' => $detail->inventaris_id,
            'jumlah_diminta' => $detail->jumlah_diminta,
        ])->all()
        : [];
    $itemsForm = old('items', $savedItems ?: [['inventaris_id' => '', 'jumlah_diminta' => '']]);
@endphp
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-5">
        <div>
            <a href="{{ $isEditing ? route('komunitas.permintaan-logistik.show', $permintaan) : route('komunitas.permintaan-logistik.index') }}" class="text-base font-bold text-teal-700">← Kembali</a>
            <span class="kicker mt-5 block">LOGISTIK KOMUNITAS</span>
            <h2 class="mt-2 text-3xl font-extrabold text-slate-800">{{ $isEditing ? 'Ubah Draft Permintaan' : 'Buat Permintaan Logistik' }}</h2>
            <p class="muted mt-2 text-base">Draft dapat diedit kapan saja. Stok diperiksa saat permintaan diajukan.</p>
        </div>
        @if ($isEditing)
            <span class="tag amber text-sm">Draft</span>
        @endif
    </header>

    @if (! $isEditing && ($penugasan->isEmpty() || $inventaris->isEmpty()))
        <section class="card flat">
            <div class="empty text-base">
                @if ($penugasan->isEmpty())
                    Belum ada penugasan yang valid untuk komunitas Anda. Permintaan logistik memerlukan titik laporan yang ditugaskan.
                    <a class="btn btn-ghost mt-5" href="{{ route('komunitas.penugasan.index') }}">Lihat penugasan</a>
                @else
                    Inventaris komunitas belum memiliki item.
                    <a class="btn btn-ghost mt-5" href="{{ route('komunitas.inventaris.create') }}">Tambah inventaris</a>
                @endif
            </div>
        </section>
    @else
        <section class="card flat">
            <form method="POST"
                action="{{ $isEditing ? route('komunitas.permintaan-logistik.update', $permintaan) : route('komunitas.permintaan-logistik.store') }}"
                class="logistics-form space-y-8"
                id="request-form">
                @csrf
                @if ($isEditing)
                    @method('PUT')
                @endif

                <div class="field">
                    <label for="penugasan_id">Titik laporan / penugasan <span class="text-red-600">*</span></label>
                    <select id="penugasan_id" name="penugasan_id" class="input {{ $errors->has('penugasan_id') ? 'err' : '' }}" required>
                        <option value="">Pilih titik laporan</option>
                        @foreach ($penugasan as $tugas)
                            <option value="{{ $tugas->id }}" @selected((string) old('penugasan_id', $permintaan?->penugasan_id) === (string) $tugas->id)>
                                {{ $tugas->laporanBanjir->kode_pelacakan }} · {{ $tugas->laporanBanjir->alamat_singkat }} ({{ $tugas->laporanBanjir->wilayah->nama_kelurahan ?? '-' }})
                            </option>
                        @endforeach
                    </select>
                    @error('penugasan_id')<div class="err-msg">{{ $message }}</div>@enderror
                    @error('permintaan')<div class="err-msg">{{ $message }}</div>@enderror
                </div>

                <div>
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h3 class="text-xl font-extrabold text-slate-800">Barang dan jumlah</h3>
                            <p class="muted mt-2 text-base">Simpan draft tanpa mengurangi stok. Ketersediaan divalidasi saat pengajuan.</p>
                        </div>
                        <button class="btn btn-ghost" type="button" id="add-item"><i data-lucide="plus"></i>Tambah barang</button>
                    </div>
                    @error('items')<div class="err-msg mb-4 text-base">{{ $message }}</div>@enderror
                    <div class="tbl-wrap rounded-xl border border-slate-200">
                        <table class="tbl logistics-table min-w-[860px]">
                            <thead>
                                <tr><th>Barang inventaris</th><th>Jumlah diminta</th><th>Aksi</th></tr>
                            </thead>
                            <tbody id="item-rows">
                                @foreach ($itemsForm as $index => $oldItem)
                                    <tr class="item-row">
                                        <td class="min-w-[420px]">
                                            <select name="items[{{ $index }}][inventaris_id]" class="input item-select" required>
                                                <option value="">Pilih barang</option>
                                                @foreach ($inventaris as $barang)
                                                    <option value="{{ $barang->id }}"
                                                        data-stok="{{ $barang->stok }}"
                                                        data-satuan="{{ $barang->satuan_tampilan }}"
                                                        data-satuan-perlu-diperbarui="{{ $barang->satuan_perlu_diperbarui ? '1' : '0' }}"
                                                        @selected((string) ($oldItem['inventaris_id'] ?? '') === (string) $barang->id)>
                                                        {{ $barang->nama_barang }} · {{ number_format($barang->stok, 0, ',', '.') }}{{ $barang->satuan_perlu_diperbarui ? '' : ' '.$barang->satuan_tampilan }} tersedia{{ $barang->satuan_perlu_diperbarui ? ' · Satuan perlu diperbarui' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <div class="item-stock muted mt-2 text-sm">Pilih barang untuk melihat stok tersedia.</div>
                                            @error("items.{$index}.inventaris_id")<div class="err-msg">{{ $message }}</div>@enderror
                                        </td>
                                        <td class="min-w-[220px]">
                                            <label class="sr-only" for="jumlah-{{ $index }}">Jumlah diminta</label>
                                            <input id="jumlah-{{ $index }}" type="number" name="items[{{ $index }}][jumlah_diminta]" class="input item-quantity" min="1" step="1" required value="{{ $oldItem['jumlah_diminta'] ?? '' }}" placeholder="Jumlah">
                                            @error("items.{$index}.jumlah_diminta")<div class="err-msg">{{ $message }}</div>@enderror
                                        </td>
                                        <td class="w-32">
                                            <button class="btn btn-ghost remove-item" type="button">Hapus</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-3 text-base text-red-700" id="item-error" hidden>Jumlah melebihi stok tersedia atau barang dipilih lebih dari sekali.</p>
                </div>

                <div class="field">
                    <label for="keterangan">Keterangan tambahan <span class="muted">(opsional)</span></label>
                    <textarea id="keterangan" name="keterangan" class="input" rows="4" maxlength="2000" placeholder="Jelaskan kebutuhan tambahan bila diperlukan">{{ old('keterangan', $permintaan?->keterangan) }}</textarea>
                    @error('keterangan')<div class="err-msg">{{ $message }}</div>@enderror
                </div>

                <div class="flex flex-wrap justify-end gap-4 border-t border-slate-200 pt-6">
                    <a class="btn btn-ghost" href="{{ $isEditing ? route('komunitas.permintaan-logistik.show', $permintaan) : route('komunitas.permintaan-logistik.index') }}">Kembali</a>
                    <button class="btn btn-ghost" type="submit" name="intent" value="draft">Simpan Draft</button>
                    <button class="btn btn-navy btn-lg" type="submit" name="intent" value="ajukan">Simpan & Ajukan</button>
                </div>
            </form>
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
if (window.lucide) window.lucide.createIcons();
const rows = document.getElementById('item-rows');
if (rows) {
    const addButton = document.getElementById('add-item');
    const form = document.getElementById('request-form');
    const error = document.getElementById('item-error');
    const reindex = () => rows.querySelectorAll('.item-row').forEach((row, index) => {
        row.querySelector('.item-select').name = `items[${index}][inventaris_id]`;
        row.querySelector('.item-quantity').name = `items[${index}][jumlah_diminta]`;
        row.querySelector('.item-quantity').id = `jumlah-${index}`;
        row.querySelector('label[for^="jumlah-"]').htmlFor = `jumlah-${index}`;
        row.querySelector('.remove-item').hidden = rows.querySelectorAll('.item-row').length === 1;
    });
    const updateStock = (row) => {
        const select = row.querySelector('.item-select');
        const option = select.selectedOptions[0];
        const stockLabel = row.querySelector('.item-stock');
        if (!option || !option.value) {
            stockLabel.textContent = 'Pilih barang untuk melihat stok tersedia.';
            return;
        }
        const satuanPerluDiperbarui = option.dataset.satuanPerluDiperbarui === '1';
        const satuan = satuanPerluDiperbarui ? '' : ` ${option.dataset.satuan}`;
        const peringatanSatuan = satuanPerluDiperbarui ? ' · Satuan perlu diperbarui' : '';
        stockLabel.textContent = `Stok tersedia: ${option.dataset.stok}${satuan}${peringatanSatuan}`;
    };
    rows.addEventListener('change', (event) => {
        if (event.target.matches('.item-select')) updateStock(event.target.closest('.item-row'));
    });
    rows.addEventListener('click', (event) => {
        if (event.target.closest('.remove-item')) {
            event.target.closest('.item-row').remove();
            reindex();
            error.hidden = true;
        }
    });
    addButton.addEventListener('click', () => {
        const template = rows.querySelector('.item-row').cloneNode(true);
        template.querySelector('.item-select').value = '';
        template.querySelector('.item-quantity').value = '';
        updateStock(template);
        rows.appendChild(template);
        reindex();
        if (window.lucide) window.lucide.createIcons();
    });
    form.addEventListener('submit', (event) => {
        const intent = event.submitter?.value || 'draft';
        const selected = [...rows.querySelectorAll('.item-select')].map((select) => select.value);
        const duplicate = selected.some((value, index) => value && selected.indexOf(value) !== index);
        const overStock = intent === 'ajukan' && [...rows.querySelectorAll('.item-row')].some((row) => {
            const select = row.querySelector('.item-select');
            const quantity = row.querySelector('.item-quantity');
            return select.value && Number(quantity.value) > Number(select.selectedOptions[0].dataset.stok);
        });
        error.hidden = !(duplicate || overStock);
        if (duplicate || overStock) event.preventDefault();
    });
    rows.querySelectorAll('.item-row').forEach(updateStock);
    reindex();
}
</script>
@endpush

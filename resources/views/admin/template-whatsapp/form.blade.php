@extends('layouts.admin')

@section('title', $template->exists ? 'Ubah Template WhatsApp' : 'Tambah Template WhatsApp')
@section('topbar_title', $template->exists ? 'Ubah Template WhatsApp' : 'Tambah Template WhatsApp')
@section('topbar_subtitle', 'Gunakan placeholder yang tersedia untuk menyusun pesan')

@section('content')
    @php
        $isiContoh = old('isi_pesan', $template->isi_pesan) ?: 'Laporan {kode} di {lokasi}. {keterangan}';
        $pratinjauContoh = strtr($isiContoh, [
            '{kode}' => 'ALR-CONTOH',
            '{lokasi}' => 'Kelurahan Contoh',
            '{keterangan}' => 'Informasi contoh untuk pratinjau.',
        ]);
    @endphp
    <div class="card max-w-3xl">
        <form method="POST" action="{{ $template->exists ? route('admin.template-whatsapp.update', $template) : route('admin.template-whatsapp.store') }}" class="grid gap-4">
            @csrf
            @if ($template->exists) @method('PUT') @endif
            <label class="grid gap-1 small font-bold" for="judul-template">Judul
                <input class="input" id="judul-template" name="judul" maxlength="100" required value="{{ old('judul', $template->judul) }}" dusk="judul-template">
            </label>
            <label class="grid gap-1 small font-bold" for="status-template">Status laporan
                <select class="input" id="status-template" name="status_laporan" required dusk="status-template">
                    <option value="">Pilih status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(old('status_laporan', $template->status_laporan) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 small font-bold" for="isi-template">Isi pesan · maksimal 1000 karakter
                <textarea class="input" id="isi-template" name="isi_pesan" rows="7" maxlength="1000" required dusk="isi-template">{{ old('isi_pesan', $template->isi_pesan) }}</textarea>
            </label>
            <p class="xs muted">Placeholder sah: {kode}, {lokasi}, {keterangan}. Contoh laporan: ALR-CONTOH · Kelurahan Contoh.</p>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                <strong>Pratinjau</strong>
                <p id="pratinjau-template" class="mt-2 whitespace-pre-line" dusk="pratinjau-template">{{ $pratinjauContoh }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-coral" type="submit" dusk="simpan-template">Simpan</button>
                <a class="btn btn-ghost" href="{{ route('admin.template-whatsapp.index') }}">Batal</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    const isiTemplate = document.getElementById('isi-template');
    const pratinjauTemplate = document.getElementById('pratinjau-template');
    const contohPlaceholder = {
        '{kode}': 'ALR-CONTOH',
        '{lokasi}': 'Kelurahan Contoh',
        '{keterangan}': 'Informasi contoh untuk pratinjau.',
    };

    isiTemplate?.addEventListener('input', () => {
        let isi = isiTemplate.value;
        Object.entries(contohPlaceholder).forEach(([placeholder, nilai]) => {
            isi = isi.split(placeholder).join(nilai);
        });
        pratinjauTemplate.textContent = isi;
    });
</script>
@endpush

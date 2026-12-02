@extends('layouts.admin')

@section('title', 'Template WhatsApp')
@section('topbar_title', 'Template WhatsApp')
@section('topbar_subtitle', 'Kelola pesan kabar berdasarkan status laporan')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">UC-27</span>
            <h1>Template WhatsApp</h1>
            <p class="muted">Placeholder yang tersedia: {kode}, {lokasi}, dan {keterangan}.</p>
        </div>
        <a href="{{ route('admin.template-whatsapp.create') }}" class="btn btn-coral" dusk="tambah-template">Tambah template</a>
    </div>

    <div class="card">
        @if ($templates->isEmpty())
            <div class="empty" dusk="template-kosong">Belum ada template. Jalankan TemplateWhatsappSeeder untuk membuat template awal.</div>
        @else
            <div class="tbl-wrap" style="overflow-x:auto">
                <table class="tbl">
                    <thead><tr><th>Status</th><th>Judul</th><th>Isi pesan</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($templates as $template)
                            <tr dusk="template-row-{{ $template->id }}">
                                <td>{{ \App\Enums\StatusLaporan::labelDari($template->status_laporan) }}</td>
                                <td class="font-bold">{{ $template->judul }}</td>
                                <td>
                                    <div class="whitespace-pre-line">{{ $template->isi_pesan }}</div>
                                    <details class="mt-2"><summary class="cursor-pointer text-sm">Pratinjau contoh</summary><p class="mt-2">{{ $template->susunPesan($laporanContoh) }}</p></details>
                                </td>
                                <td>
                                    <div class="flex flex-wrap gap-2">
                                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.template-whatsapp.edit', $template) }}" dusk="edit-template-{{ $template->id }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.template-whatsapp.destroy', $template) }}" onsubmit="return confirm('Hapus template? Kabar untuk status ini tidak dapat dikirim sampai template dibuat kembali. Riwayat kabar lama tetap tersimpan.')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-ghost btn-sm" type="submit" dusk="hapus-template-{{ $template->id }}">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($templates->hasPages())<div class="mt-5">{{ $templates->links() }}</div>@endif
        @endif
    </div>
@endsection

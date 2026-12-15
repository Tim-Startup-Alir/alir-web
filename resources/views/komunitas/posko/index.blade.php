@extends('layouts.komunitas')

@section('title', 'Posko & Area Layanan')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">PORTAL KOMUNITAS</span>
            <h2>Posko &amp; Area Layanan</h2>
            <p class="muted">Kelola titik posko, radius jangkauan, dan persetujuan penampilan area layanan pada peta publik ALIR.</p>
        </div>
        <a href="{{ route('komunitas.posko.create') }}" class="btn btn-coral" dusk="tambah-posko">
            <i data-lucide="plus"></i>Tambah Posko
        </a>
    </div>

    {{-- S8: Persetujuan izin tampil publik hanya diatur oleh komunitas sendiri --}}
    <section class="card flat" aria-labelledby="izin-publik-judul">
        <div class="row between wrapx" style="gap:16px">
            <div style="max-width:680px">
                <div class="row" style="gap:8px;margin-bottom:6px">
                    <span class="tag {{ $komunitas->izin_tampil_publik ? 'teal' : 'amber' }}" dusk="status-izin-publik">
                        {{ $komunitas->izin_tampil_publik ? 'Tampil di Peta Publik' : 'Disembunyikan dari Publik' }}
                    </span>
                </div>
                <h3 id="izin-publik-judul" class="text-base">Persetujuan Penampilan Posko &amp; Area Layanan Publik</h3>
                <p class="small muted mt-1">
                    Dengan mengaktifkan opsi ini, titik posko dan lingkaran radius layanan komunitas Anda ditampilkan kepada masyarakat pada peta publik di beranda ALIR.
                    Nomor WhatsApp dan kontak pribadi PIC tetap tidak pernah ditampilkan ke publik.
                </p>
            </div>
            <form method="POST" action="{{ route('komunitas.posko.izin-publik') }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="izin_tampil_publik" value="{{ $komunitas->izin_tampil_publik ? '0' : '1' }}">
                <button type="submit"
                    class="btn {{ $komunitas->izin_tampil_publik ? 'btn-ghost' : 'btn-teal' }}"
                    dusk="toggle-izin-publik">
                    <i data-lucide="{{ $komunitas->izin_tampil_publik ? 'eye-off' : 'eye' }}"></i>
                    {{ $komunitas->izin_tampil_publik ? 'Sembunyikan dari Peta Publik' : 'Tampilkan di Peta Publik' }}
                </button>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="tbl-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Nama Posko</th>
                        <th>Alamat</th>
                        <th>Koordinat</th>
                        <th>Radius Layanan</th>
                        <th>Cakupan Wilayah</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($poskoList as $posko)
                        @php $wilayahPosko = $posko->wilayahCakupan(); @endphp
                        <tr>
                            <td>
                                <b>{{ $posko->nama }}</b>
                                @if ($posko->id === $poskoUtamaId)
                                    <span class="tag navy ml-1">Utama</span>
                                @endif
                            </td>
                            <td class="small muted">{{ $posko->alamat ?: 'Belum diisi' }}</td>
                            <td class="mono small">{{ $posko->latitude }}, {{ $posko->longitude }}</td>
                            <td class="mono"><b>{{ number_format($posko->radius_m, 0, ',', '.') }} m</b></td>
                            <td>
                                @if ($wilayahPosko)
                                    <span class="tag teal">{{ $wilayahPosko->nama_kelurahan }}</span>
                                @else
                                    <span class="tag amber">Di luar 3 kelurahan pilot</span>
                                @endif
                            </td>
                            <td>
                                <div class="row" style="justify-content:flex-end;gap:8px">
                                    <a href="{{ route('komunitas.posko.edit', $posko) }}" class="btn btn-sm btn-ghost" dusk="edit-posko-{{ $posko->id }}">
                                        <i data-lucide="pencil"></i>Ubah
                                    </a>
                                    <form method="POST" action="{{ route('komunitas.posko.destroy', $posko) }}"
                                        onsubmit="return confirm('Yakin ingin menghapus posko {{ addslashes($posko->nama) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-red" dusk="hapus-posko-{{ $posko->id }}">
                                            <i data-lucide="trash-2"></i>Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">Belum ada posko terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@extends($routePrefix === 'admin' ? 'layouts.admin' : 'layouts.komunitas')

@section('title', 'Notifikasi')
@section('topbar_title', 'Notifikasi')
@section('topbar_subtitle', 'Pemberitahuan aktivitas ALIR')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">PUSAT INFORMASI</span>
            <h1>Notifikasi</h1>
            <p class="muted">Pemberitahuan laporan, penugasan, logistik, dan donasi.</p>
        </div>
        @if ($notifikasi->total() > 0)
            <form method="POST" action="{{ route($routePrefix.'.notifikasi.baca-semua') }}">
                @csrf
                <button class="btn btn-ghost" type="submit" dusk="notifikasi-baca-semua">Tandai semua dibaca</button>
            </form>
        @endif
    </div>

    <div class="card">
        <form method="GET" action="{{ route($routePrefix.'.notifikasi.index') }}" class="flex flex-wrap items-center gap-3 mb-5">
            <label for="filter-notifikasi" class="small font-bold">Tampilkan</label>
            <select id="filter-notifikasi" name="status" class="input" dusk="filter-notifikasi">
                <option value="belum_dibaca" @selected($belumDibaca)>Belum dibaca</option>
                <option value="semua" @selected(! $belumDibaca)>Semua notifikasi</option>
            </select>
            <button type="submit" class="btn btn-navy btn-sm" dusk="terapkan-filter-notifikasi">Terapkan</button>
        </form>

        @forelse ($notifikasi as $item)
            <article class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 py-4" dusk="notifikasi-item-{{ $item->id }}">
                <div class="min-w-0 flex-1">
                    <p class="font-bold">{{ $item->data['pesan'] ?? 'Notifikasi baru.' }}</p>
                    <p class="xs muted">{{ $item->created_at?->format('d-m-Y H:i') }}</p>
                    @if ($item->tautan_aman)
                        <a href="{{ $item->tautan_aman }}" class="btn btn-ghost btn-sm mt-2">Buka</a>
                    @endif
                </div>
                @if (is_null($item->read_at))
                    <form method="POST" action="{{ route($routePrefix.'.notifikasi.baca', $item->id) }}">
                        @csrf
                        @method('PATCH')
                        <button class="btn btn-ghost btn-sm" type="submit" dusk="notifikasi-baca-{{ $item->id }}">Tandai dibaca</button>
                    </form>
                @else
                    <span class="tag teal">Sudah dibaca</span>
                @endif
            </article>
        @empty
            <div class="empty" dusk="notifikasi-kosong">Belum ada notifikasi.</div>
        @endforelse

        @if ($notifikasi->hasPages())
            <div class="mt-5">{{ $notifikasi->links() }}</div>
        @endif
    </div>
@endsection

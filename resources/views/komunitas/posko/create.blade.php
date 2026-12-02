@extends('layouts.komunitas')

@section('title', 'Tambah Posko')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">POSKO &amp; AREA LAYANAN</span>
            <h2>Tambah Posko Baru</h2>
            <p class="muted">Tandai lokasi posko pada peta atau isi koordinat serta radius jangkauan layanan.</p>
        </div>
        <a href="{{ route('komunitas.posko.index') }}" class="btn btn-ghost">Kembali</a>
    </div>

    <div class="card max-w-4xl">
        <form method="POST" action="{{ route('komunitas.posko.store') }}" class="col gap-5" novalidate>
            @csrf
            @include('komunitas.posko._form', ['komunitas' => $komunitas, 'wilayahList' => $wilayahList])
            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('komunitas.posko.index') }}" class="btn btn-ghost">Batal</a>
                <button type="submit" class="btn btn-coral" dusk="submit-posko">Simpan Posko</button>
            </div>
        </form>
    </div>
@endsection

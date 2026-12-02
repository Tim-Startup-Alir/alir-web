@extends('layouts.komunitas')

@section('title', 'Ubah Posko')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">POSKO &amp; AREA LAYANAN</span>
            <h2>Ubah Posko: {{ $posko->nama }}</h2>
            <p class="muted">Perbarui nama, lokasi titik koordinat, atau radius area layanan posko.</p>
        </div>
        <a href="{{ route('komunitas.posko.index') }}" class="btn btn-ghost">Kembali</a>
    </div>

    <div class="card max-w-4xl">
        <form method="POST" action="{{ route('komunitas.posko.update', $posko) }}" class="col gap-5" novalidate>
            @csrf
            @method('PUT')
            @include('komunitas.posko._form', ['komunitas' => $komunitas, 'posko' => $posko, 'wilayahList' => $wilayahList])
            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('komunitas.posko.index') }}" class="btn btn-ghost">Batal</a>
                <button type="submit" class="btn btn-coral" dusk="submit-posko">Simpan Perubahan</button>
            </div>
        </form>
    </div>
@endsection

@extends('layouts.komunitas')

@section('title', 'Tambah Inventaris')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <a href="{{ route('komunitas.inventaris.index') }}" class="text-sm font-bold text-teal-700">← Kembali ke inventaris</a>
        <h2 class="mt-3 text-2xl font-extrabold text-slate-800">Tambah item inventaris</h2>
        <p class="muted mt-1">Stok awal dimulai dari nol. Tambahkan stok melalui mutasi masuk agar tercatat.</p>
    </header>
    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.inventaris.store') }}" class="space-y-5">
            @csrf
            @include('komunitas.inventaris._form')
            <div class="flex flex-wrap justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.inventaris.index') }}">Batal</a>
                <button class="btn btn-navy" type="submit">Simpan item</button>
            </div>
        </form>
    </section>
</div>
@endsection

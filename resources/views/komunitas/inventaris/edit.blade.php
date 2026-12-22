@extends('layouts.komunitas')

@section('title', 'Edit Inventaris')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <a href="{{ route('komunitas.inventaris.show', $item) }}" class="text-sm font-bold text-teal-700">← Kembali ke detail item</a>
        <h2 class="mt-3 text-2xl font-extrabold text-slate-800">Ubah data inventaris</h2>
        <p class="muted mt-1">Perubahan data item tidak mengubah jumlah stok.</p>
    </header>
    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.inventaris.update', $item) }}" class="space-y-5">
            @csrf
            @method('PUT')
            @include('komunitas.inventaris._form', ['inventarisItem' => $item])
            <div class="flex flex-wrap justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.inventaris.show', $item) }}">Batal</a>
                <button class="btn btn-navy" type="submit">Simpan perubahan</button>
            </div>
        </form>
    </section>
</div>
@endsection

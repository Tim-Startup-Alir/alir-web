@extends('layouts.komunitas')

@section('title', 'Ubah Wishlist')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <a href="{{ route('komunitas.wishlist.show', $wishlist) }}" class="text-sm font-bold text-teal-700">← Kembali ke detail wishlist</a>
        <h2 class="mt-3 text-2xl font-extrabold text-slate-800">Ubah wishlist kebutuhan</h2>
        <p class="muted mt-1">Perbarui detail kebutuhan {{ $wishlist->nama_barang }}.</p>
    </header>
    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.wishlist.update', $wishlist) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')
            @include('komunitas.wishlist._form')
            <div class="flex flex-wrap justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.wishlist.show', $wishlist) }}">Batal</a>
                <button class="btn btn-navy" type="submit">Simpan perubahan</button>
            </div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush

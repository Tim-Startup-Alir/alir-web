@extends('layouts.komunitas')

@section('title', 'Posting Wishlist')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <a href="{{ route('komunitas.wishlist.index') }}" class="text-sm font-bold text-teal-700">← Kembali ke wishlist</a>
        <h2 class="mt-3 text-2xl font-extrabold text-slate-800">Posting wishlist kebutuhan</h2>
        <p class="muted mt-1">Isi detail kebutuhan, target dana (harus lebih dari nol), dan tenggat penggalangan.</p>
    </header>
    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.wishlist.store') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @include('komunitas.wishlist._form')
            <div class="flex flex-wrap justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.wishlist.index') }}">Batal</a>
                <button class="btn btn-navy" type="submit" dusk="simpan-wishlist">Posting wishlist</button>
            </div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush

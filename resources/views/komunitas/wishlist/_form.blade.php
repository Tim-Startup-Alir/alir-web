@php
    $wishlistItem = $wishlist ?? null;
    $tenggatValue = old('tenggat', $wishlistItem?->tenggat?->format('Y-m-d'));
@endphp
<div class="grid-alir g2">
    <div class="field">
        <label for="nama_barang">Nama item kebutuhan <span class="text-red-600">*</span></label>
        <input id="nama_barang" name="nama_barang" type="text" maxlength="255" required
            class="input {{ $errors->has('nama_barang') ? 'err' : '' }}"
            value="{{ old('nama_barang', $wishlistItem?->nama_barang) }}"
            placeholder="Mis. Beras 5 kg, Selimut, atau Pompa Air">
        @error('nama_barang')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="kategori">Kategori <span class="text-red-600">*</span></label>
        <select id="kategori" name="kategori" class="input {{ $errors->has('kategori') ? 'err' : '' }}" required>
            <option value="">Pilih kategori</option>
            @foreach (['pangan', 'sandang', 'papan'] as $kategori)
                <option value="{{ $kategori }}" @selected(old('kategori', $wishlistItem?->kategori) === $kategori)>{{ ucfirst($kategori) }}</option>
            @endforeach
        </select>
        @error('kategori')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="target_jumlah">Jumlah kebutuhan <span class="text-red-600">*</span></label>
        <input id="target_jumlah" name="target_jumlah" type="number" min="1" max="4294967295" step="1" required
            class="input {{ $errors->has('target_jumlah') ? 'err' : '' }}"
            value="{{ old('target_jumlah', $wishlistItem?->target_jumlah ?? 1) }}">
        @error('target_jumlah')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="satuan">Satuan <span class="text-red-600">*</span></label>
        <input id="satuan" name="satuan" type="text" maxlength="30" required
            class="input {{ $errors->has('satuan') ? 'err' : '' }}"
            value="{{ old('satuan', $wishlistItem?->satuan) }}"
            placeholder="Mis. paket, dus, unit, atau set">
        @error('satuan')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="harga_satuan">Estimasi harga satuan (Rp) <span class="text-red-600">*</span></label>
        <input id="harga_satuan" name="harga_satuan" type="number" min="1" max="1000000000" step="1" required
            class="input {{ $errors->has('harga_satuan') ? 'err' : '' }}"
            value="{{ old('harga_satuan', $wishlistItem?->harga_satuan) }}"
            placeholder="Mis. 68000">
        <p class="muted text-sm">Target dana dihitung otomatis: jumlah &times; harga satuan (<strong id="preview-target-dana" class="text-slate-800">Rp 0</strong>).</p>
        @error('harga_satuan')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="urgensi">Tingkat urgensi <span class="text-red-600">*</span></label>
        <select id="urgensi" name="urgensi" class="input {{ $errors->has('urgensi') ? 'err' : '' }}" required>
            @foreach (['normal' => 'Normal', 'mendesak' => 'Mendesak', 'kritis' => 'Kritis'] as $val => $label)
                <option value="{{ $val }}" @selected(old('urgensi', $wishlistItem?->urgensi ?? 'normal') === $val)>{{ $label }}</option>
            @endforeach
        </select>
        @error('urgensi')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="tenggat">Tenggat kebutuhan <span class="text-red-600">*</span></label>
        <input id="tenggat" name="tenggat" type="date" required
            class="input {{ $errors->has('tenggat') ? 'err' : '' }}"
            value="{{ $tenggatValue }}">
        @error('tenggat')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="gambar">Foto item (opsional)</label>
        <input id="gambar" name="gambar" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png"
            class="input {{ $errors->has('gambar') ? 'err' : '' }}">
        <p class="muted text-sm">Format JPG atau PNG maks {{ $fotoMb }} MB.@if ($wishlistItem?->gambar_path) Kosongkan bila foto lama tetap dipakai.@endif</p>
        @error('gambar')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
</div>

@if ($wishlistItem?->gambar_path)
    <div class="mt-3">
        <p class="muted mb-2 text-sm font-semibold">Foto item saat ini:</p>
        <img src="{{ route('komunitas.wishlist.gambar', $wishlistItem) }}" alt="Foto {{ $wishlistItem->nama_barang }}" class="h-32 w-48 rounded-xl border border-slate-200 object-cover">
    </div>
@endif

@push('scripts')
<script>
(() => {
    const jumlahEl = document.getElementById('target_jumlah');
    const hargaEl = document.getElementById('harga_satuan');
    const outEl = document.getElementById('preview-target-dana');
    if (!jumlahEl || !hargaEl || !outEl) return;

    const hitung = () => {
        const j = Math.max(0, parseInt(jumlahEl.value || '0', 10));
        const h = Math.max(0, parseInt(hargaEl.value || '0', 10));
        outEl.textContent = 'Rp ' + (j * h).toLocaleString('id-ID');
    };

    jumlahEl.addEventListener('input', hitung);
    hargaEl.addEventListener('input', hitung);
    hitung();
})();
</script>
@endpush

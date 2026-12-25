@php
    $inventarisItem = $inventarisItem ?? null;
    $nilaiSatuan = old('satuan', $inventarisItem?->satuan);
    $satuanPerluDiperbarui = $inventarisItem?->satuan_perlu_diperbarui ?? false;
    $nilaiSatuan = is_string($nilaiSatuan) && preg_match('/\d/', $nilaiSatuan) === 1
        ? ''
        : $nilaiSatuan;
@endphp
<div class="grid-alir g2">
    <div class="field">
        <label for="nama_barang">Nama item <span class="text-red-600">*</span></label>
        <input id="nama_barang" name="nama_barang" type="text" maxlength="255" required
            class="input {{ $errors->has('nama_barang') ? 'err' : '' }}"
            value="{{ old('nama_barang', $inventarisItem?->nama_barang) }}" placeholder="Mis. Paket makanan">
        @error('nama_barang')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="kategori">Kategori <span class="text-red-600">*</span></label>
        <select id="kategori" name="kategori" class="input {{ $errors->has('kategori') ? 'err' : '' }}" required>
            <option value="">Pilih kategori</option>
            @foreach (['pangan', 'sandang', 'papan', 'kesehatan', 'peralatan'] as $kategori)
                <option value="{{ $kategori }}" @selected(old('kategori', $inventarisItem?->kategori) === $kategori)>{{ ucfirst($kategori) }}</option>
            @endforeach
        </select>
        @error('kategori')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="satuan">Satuan <span class="text-red-600">*</span></label>
        <input id="satuan" name="satuan" type="text" maxlength="30" required
            class="input {{ $errors->has('satuan') ? 'err' : '' }}"
            value="{{ $nilaiSatuan }}" placeholder="Mis. paket, pcs, dus, kg, atau liter" aria-describedby="satuan-help">
        <p id="satuan-help" class="muted text-sm">Isi nama unit tanpa angka, misalnya pcs, paket, dus, kg, liter, atau box.</p>
        @if ($satuanPerluDiperbarui)
            <p class="text-sm font-semibold text-amber-700">Satuan lama mengandung angka dan perlu diperbarui. Isi nama unit yang benar; data lama tidak berubah sebelum formulir disimpan.</p>
        @endif
        @error('satuan')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="stok_minimum">Batas stok minimum <span class="text-red-600">*</span></label>
        <input id="stok_minimum" name="stok_minimum" type="number" min="0" max="4294967295" step="1" required
            class="input {{ $errors->has('stok_minimum') ? 'err' : '' }}"
            value="{{ old('stok_minimum', $inventarisItem?->stok_minimum ?? 0) }}">
        @error('stok_minimum')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
</div>

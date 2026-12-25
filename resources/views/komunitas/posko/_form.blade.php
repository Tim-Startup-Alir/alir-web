@php
    $poskoModel = $posko ?? null;
    $minRadius = (int) config('alir.posko.radius_min_m', 100);
    $maxRadius = (int) config('alir.posko.radius_max_m', 10000);
    $latDefault = old('latitude', $poskoModel?->latitude ?? $komunitas->wilayah?->latitude ?? config('alir.peta.pusat_default.0'));
    $lngDefault = old('longitude', $poskoModel?->longitude ?? $komunitas->wilayah?->longitude ?? config('alir.peta.pusat_default.1'));
    $radiusDefault = old('radius_m', $poskoModel?->radius_m ?? 1500);
    $wilayahJson = $wilayahList->map(fn ($w) => [
        'nama' => $w->nama_kelurahan,
        'lat' => (float) $w->latitude,
        'lng' => (float) $w->longitude,
        'radius' => (int) ($w->radius_cakupan_m ?? config('alir.wilayah.radius_cakupan_default_m', 1500)),
        'batas' => $w->batas_wilayah,
    ])->values();
@endphp

@push('scripts')
    @vite('resources/js/komunitas/posko-picker.js')
@endpush

<div class="grid-alir g2">
    <div class="field">
        <label for="nama">Nama Posko <span class="text-red-600">*</span></label>
        <input id="nama" name="nama" type="text" class="input {{ $errors->has('nama') ? 'err' : '' }}"
            value="{{ old('nama', $poskoModel?->nama) }}" placeholder="Mis. Posko Balai Kelurahan Tirto" required>
        @error('nama')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="radius_m">Radius Area Layanan (meter) <span class="text-red-600">*</span></label>
        <input id="radius_m" name="radius_m" type="number" min="{{ $minRadius }}" max="{{ $maxRadius }}"
            class="input {{ $errors->has('radius_m') ? 'err' : '' }}" value="{{ $radiusDefault }}" required>
        <span class="xs muted">Rentang yang diizinkan: {{ number_format($minRadius, 0, ',', '.') }} &ndash; {{ number_format($maxRadius, 0, ',', '.') }} meter.</span>
        @error('radius_m')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field md:col-span-2">
        <label for="alamat">Alamat / Patokan Lokasi</label>
        <input id="alamat" name="alamat" type="text" class="input {{ $errors->has('alamat') ? 'err' : '' }}"
            value="{{ old('alamat', $poskoModel?->alamat) }}" placeholder="Alamat singkat posko">
        @error('alamat')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
</div>

<div class="field">
    <label>Klik Peta untuk Menandai Lokasi &amp; Pratinjau Radius</label>
    <div id="posko-picker-map" class="map" style="height:280px"
        data-lat="{{ $latDefault }}" data-lng="{{ $lngDefault }}" data-radius="{{ $radiusDefault }}"
        data-wilayah="{{ json_encode($wilayahJson, JSON_UNESCAPED_UNICODE) }}"></div>
</div>

<div class="grid-alir g2">
    <div class="field">
        <label for="latitude">Latitude <span class="text-red-600">*</span></label>
        <input id="latitude" name="latitude" type="text" class="input {{ $errors->has('latitude') ? 'err' : '' }}"
            value="{{ $latDefault }}" required>
        @error('latitude')<div class="err-msg">{{ $message }}</div>@enderror
    </div>

    <div class="field">
        <label for="longitude">Longitude <span class="text-red-600">*</span></label>
        <input id="longitude" name="longitude" type="text" class="input {{ $errors->has('longitude') ? 'err' : '' }}"
            value="{{ $lngDefault }}" required>
        @error('longitude')<div class="err-msg">{{ $message }}</div>@enderror
    </div>
</div>

<div class="p-4 rounded-2xl bg-amber-50 border border-amber-200">
    <label class="check">
        <input type="checkbox" name="pernyataan_luar_cakupan" value="1"
            @checked(old('pernyataan_luar_cakupan', $poskoModel?->pernyataan_luar_cakupan_pada !== null))>
        <span class="text-sm font-semibold text-amber-900">
            Jika koordinat posko berada di luar 3 kelurahan pilot, komunitas menyatakan siap menanggung risiko jarak layanan.
        </span>
    </label>
    @error('pernyataan_luar_cakupan')
        <div class="err-msg mt-2">{{ $message }}</div>
    @enderror
</div>

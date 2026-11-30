@php $l = $item ?? null; @endphp
<label class="text-sm">{{ __('Nama') }}
    <input name="name" required value="{{ old('name', $l?->name) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Kode (gaya UN/LOCODE)') }}
    <input name="code" required value="{{ old('code', $l?->code) }}" placeholder="{{ __('mis.') }} NLRTM" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Jenis') }}
    <select name="type" class="w-full border rounded-lg px-3 py-2">
        @foreach(['port' => __('Pelabuhan'), 'airport' => __('Bandara'), 'warehouse' => __('Gudang'), 'city' => __('Kota')] as $t => $tLabel)<option value="{{ $t }}" @selected(old('type', $l?->type ?? 'port') === $t)>{{ $tLabel }}</option>@endforeach
    </select></label>
<label class="text-sm">{{ __('Kota') }}
    <input name="city" value="{{ old('city', $l?->city) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Negara') }}
    <input name="country" required value="{{ old('country', $l?->country) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Lintang') }}
    <input name="latitude" type="number" step="any" required value="{{ old('latitude', $l?->latitude) }}" class="geo-lat w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Bujur') }}
    <input name="longitude" type="number" step="any" required value="{{ old('longitude', $l?->longitude) }}" class="geo-lng w-full border rounded-lg px-3 py-2"></label>

{{-- Geocoding helper (external API: OpenStreetMap Nominatim, through our own /geocode endpoint) --}}
<div class="md:col-span-3 geo-box bg-slate-50 rounded-lg p-3 text-sm">
    <p class="font-medium mb-1">{{ __('Cari koordinat dari nama tempat') }}</p>
    <div class="flex gap-2">
        <input type="text" class="geo-q flex-1 border rounded-lg px-3 py-2" placeholder="{{ __('mis.') }} Port of Rotterdam">
        <button type="button" class="geo-btn border rounded-lg px-4 py-2 hover:bg-white">{{ __('Cari') }}</button>
    </div>
    <p class="geo-msg text-slate-500 mt-1"></p>
    <ul class="geo-results mt-1 space-y-1"></ul>
</div>

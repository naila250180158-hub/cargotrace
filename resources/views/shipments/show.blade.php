@extends('layouts.app')
@section('title', $shipment->shipment_number)
@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@endpush

@section('content')
@php $status = $shipment->current_status; @endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <a href="{{ route('shipments.index') }}" class="text-sm text-slate-500 underline">{{ __('← Semua pengiriman') }}</a>
        <h1 class="text-2xl font-bold mt-1">{{ $shipment->shipment_number }}
            @include('partials.status-badge', ['status' => $status])
            @include('partials.delay-badge', ['delay' => $delay])
        </h1>
        <p class="text-slate-500">{{ $shipment->origin->name }} ({{ $shipment->origin->code }}) → {{ $shipment->destination->name }} ({{ $shipment->destination->code }})</p>
    </div>
    <div class="flex gap-2">
        @can('update', $shipment)
            @unless($status->isTerminal())
                <a href="{{ route('shipments.edit', $shipment) }}" class="border rounded-lg px-4 py-2 text-sm hover:bg-slate-100">{{ __('Ubah') }}</a>
            @endunless
        @endcan
        @can('delete', $shipment)
            @if($status === App\Enums\ShipmentStatus::Created)
                <form method="POST" action="{{ route('shipments.destroy', $shipment) }}" onsubmit="return confirm('{{ __('Hapus pengiriman ini?') }}')">
                    @csrf @method('DELETE')
                    <button class="border border-rose-300 text-rose-700 rounded-lg px-4 py-2 text-sm hover:bg-rose-50">{{ __('Hapus') }}</button>
                </form>
            @endif
        @endcan
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mb-4">
    <div class="bg-white rounded-xl shadow-sm p-4 text-sm">
        <h2 class="font-semibold mb-2">{{ __('Detail') }}</h2>
        <dl class="grid grid-cols-2 gap-y-1">
            <dt class="text-slate-500">{{ __('Pelanggan') }}</dt><dd>{{ $shipment->customer->name }}</dd>
            <dt class="text-slate-500">{{ __('Pengangkut') }}</dt><dd>{{ $shipment->carrier->name }}</dd>
            <dt class="text-slate-500">{{ __('Jenis kargo') }}</dt><dd>{{ $shipment->cargo_type }}</dd>
            <dt class="text-slate-500">{{ __('Berat') }}</dt><dd>{{ number_format($shipment->weight_kg, 2) }} kg</dd>
            <dt class="text-slate-500">{{ __('Volume') }}</dt><dd>{{ number_format($shipment->volume_cbm, 2) }} m³</dd>
            <dt class="text-slate-500">{{ __('Nilai kargo') }}</dt><dd>{{ App\Support\Money::withDisplay($shipment->cargo_value, $shipment->cargo_value_currency) }}</dd>
            <dt class="text-slate-500">{{ __('Biaya pengiriman') }}</dt><dd>{{ App\Support\Money::withDisplay($shipment->shipping_cost, $shipment->shipping_cost_currency) }}</dd>
            <dt class="text-slate-500">{{ __('Operator') }}</dt><dd>{{ $shipment->assignedOperator?->name ?? '–' }}</dd>
            <dt class="text-slate-500">{{ __('Est. berangkat') }}</dt><dd>{{ $shipment->expected_departure_at->format('d M Y H:i') }}</dd>
            <dt class="text-slate-500">{{ __('Est. tiba') }}</dt><dd>{{ $shipment->expected_arrival_at->format('d M Y H:i') }}</dd>
            <dt class="text-slate-500">{{ __('Perkiraan (ETA)') }}</dt><dd class="font-medium">{{ $shipment->estimated_arrival_at->format('d M Y H:i') }}</dd>
            <dt class="text-slate-500">{{ __('Terkirim') }}</dt><dd>{{ $shipment->delivered_at?->format('d M Y H:i') ?? '–' }}</dd>
        </dl>
        @if($shipment->notes)<p class="mt-2 text-slate-600 border-t pt-2">{{ $shipment->notes }}</p>@endif
    </div>

    <div class="bg-white rounded-xl shadow-sm p-4 text-sm">
        <h2 class="font-semibold mb-2">{{ __('ETA &amp; aturan keterlambatan') }}</h2>
        <p class="mb-2">{{ $delay['reason'] }}</p>
        <dl class="grid grid-cols-2 gap-y-1 text-xs text-slate-600 bg-slate-50 rounded-lg p-2">
            <dt>{{ __('Estimasi tiba') }}</dt><dd>{{ $shipment->expected_arrival_at->format('d M H:i') }}</dd>
            <dt>{{ __('Dibandingkan dengan') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($delay['values']['reference_arrival_at'])->format('d M H:i') }} ({{ $delay['basis'] }})</dd>
            <dt>{{ __('Keterlambatan') }}</dt><dd>{{ __(':h jam', ['h' => $delay['delay_hours']]) }}</dd>
            <dt>{{ __('LOW sampai') }}</dt><dd>{{ __(':h jam', ['h' => $delay['values']['low_max_hours']]) }}</dd>
            <dt>{{ __('HIGH di atas') }}</dt><dd>{{ __(':h jam', ['h' => $delay['values']['high_threshold_hours']]) }}</dd>
        </dl>
        <h3 class="font-semibold mt-3 mb-1">{{ __('Lokasi saat ini') }}</h3>
        @if($currentEvent)
            <p>{{ $currentEvent->location_name ?? __('Posisi tercatat') }}
               <span class="text-slate-500">· {{ $currentEvent->occurred_at->format('d M Y H:i') }}</span></p>
            <p class="text-xs text-slate-400">{{ $currentEvent->latitude }}, {{ $currentEvent->longitude }}</p>
        @else
            <p class="text-slate-500">{{ __('Belum ada posisi dilaporkan (peta menampilkan titik asal).') }}</p>
        @endif
    </div>

    <div class="bg-white rounded-xl shadow-sm p-4 text-sm">
        <h2 class="font-semibold mb-2">{{ __('Cuaca di posisi terakhir') }}</h2>
        <div id="weather" class="text-slate-500">{{ __('Memuat…') }}</div>
        <p class="text-xs text-slate-400 mt-2">{{ __('Hanya informasi – cuaca tidak dipakai untuk memprediksi keterlambatan.') }}</p>
        <h3 class="font-semibold mt-4 mb-1">{{ __('Barang kargo') }}</h3>
        <table class="w-full text-xs">
            @foreach($shipment->items as $item)
                <tr class="border-b last:border-0"><td class="py-1">{{ $item->description }}</td><td class="text-right">× {{ $item->quantity }}</td></tr>
            @endforeach
        </table>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm p-4 mb-4">
    <h2 class="font-semibold mb-2">{{ __('Peta rute') }}</h2>
    <div id="map" class="h-96 rounded-lg z-0"></div>
    <p id="mapMsg" class="text-sm text-slate-500 mt-1"></p>
    <p class="text-xs text-slate-400 mt-1">{{ __('🟢 asal · 🔴 tujuan · 🔵 titik pelacakan · 🟠 pengecualian') }}</p>
</div>

<div class="grid lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl shadow-sm p-4">
        <h2 class="font-semibold mb-3">{{ __('Lini masa') }}</h2>
        <ol class="relative border-l-2 border-slate-200 ml-2 space-y-4">
            @forelse($events as $ev)
                <li class="ml-4">
                    <span class="absolute -left-[7px] w-3 h-3 rounded-full {{ $ev->is_exception ? 'bg-orange-500' : 'bg-gold-500' }}"></span>
                    <p class="text-sm font-medium {{ $ev->is_exception ? 'text-orange-700' : '' }}">
                        {{ $ev->event_type->label() }}
                        @if($ev->event_type === App\Enums\EventType::StatusChange) → {{ $ev->status->label() }} @endif
                    </p>
                    <p class="text-xs text-slate-500">{{ $ev->occurred_at->format('d M Y H:i') }}
                        @if($ev->location_name) · {{ $ev->location_name }} @endif
                        · {{ __('oleh') }} {{ $ev->creator->name }}</p>
                    @if($ev->description)<p class="text-sm text-slate-700">{{ $ev->description }}</p>@endif
                </li>
            @empty
                <li class="ml-4 text-sm text-slate-400">{{ __('Belum ada peristiwa pelacakan.') }}</li>
            @endforelse
        </ol>
    </div>

    <div class="space-y-4">
        <div class="bg-white rounded-xl shadow-sm p-4">
            <h2 class="font-semibold mb-2">{{ __('Pengecualian') }}</h2>
            @forelse($exceptions as $ex)
                <div class="border rounded-lg p-3 mb-2 text-sm">
                    <p class="font-medium">{{ $ex->type->label() }}
                        <span class="ml-1 px-1.5 py-0.5 rounded text-xs {{ $ex->severity->color() }}">{{ $ex->severity->label() }}</span>
                        <span class="ml-1 px-1.5 py-0.5 rounded text-xs bg-slate-100">{{ $ex->status->label() }}</span></p>
                    <p>{{ $ex->description }}</p>
                    <p class="text-xs text-slate-500">{{ __('Terdeteksi') }} {{ $ex->detected_at->format('d M Y H:i') }} {{ __('oleh') }} {{ $ex->reporter->name }}
                        @if($ex->resolved_at) · {{ __('selesai') }} {{ $ex->resolved_at->format('d M Y H:i') }} ({{ __(':h jam', ['h' => $ex->resolutionHours()]) }})@endif</p>
                    @if($ex->resolution_notes)<p class="text-xs text-emerald-700">{{ __('Penyelesaian') }}: {{ $ex->resolution_notes }}</p>@endif

                    @if($canManage && $ex->status->isActive())
                        <form method="POST" action="{{ route('exceptions.update', $ex) }}" class="mt-2 grid grid-cols-2 gap-2">
                            @csrf @method('PATCH')
                            <select name="status" class="border rounded px-2 py-1">
                                @foreach($ex->status->allowedNext() as $next)<option value="{{ $next->value }}">→ {{ $next->label() }}</option>@endforeach
                            </select>
                            <input name="resolution_notes" placeholder="{{ __('Catatan penyelesaian (wajib untuk menyelesaikan)') }}" class="border rounded px-2 py-1">
                            <button class="col-span-2 bg-slate-800 text-white rounded py-1 hover:bg-slate-600">{{ __('Perbarui pengecualian') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-400">{{ __('Belum ada pengecualian.') }}</p>
            @endforelse
        </div>

        @if($canManage)
            <div class="bg-white rounded-xl shadow-sm p-4">
                <h2 class="font-semibold mb-2">{{ __('Tambah peristiwa pelacakan') }}</h2>
                @if($status->isTerminal())
                    <p class="text-sm text-slate-500">{{ __('Pengiriman ini berstatus :s; tidak bisa menambah peristiwa lagi.', ['s' => $status->label()]) }}</p>
                @else
                    <form method="POST" action="{{ route('shipments.tracking.store', $shipment) }}" class="grid grid-cols-2 gap-2 text-sm">
                        @csrf
                        <label class="col-span-1">{{ __('Jenis peristiwa') }}
                            <select name="event_type" id="event_type" class="w-full border rounded px-2 py-1">
                                @foreach(App\Enums\EventType::manualValues() as $v)
                                    <option value="{{ $v }}" @selected(old('event_type') === $v)>{{ App\Enums\EventType::from($v)->label() }}</option>
                                @endforeach
                            </select></label>
                        <label class="col-span-1" id="statusRow">{{ __('Status baru') }}
                            <select name="status" class="w-full border rounded px-2 py-1">
                                @foreach($status->allowedNext() as $next)<option value="{{ $next->value }}">{{ $next->label() }}</option>@endforeach
                            </select></label>
                        <label class="col-span-1">{{ __('Waktu kejadian') }}
                            <input type="datetime-local" name="occurred_at" value="{{ old('occurred_at', now()->format('Y-m-d\TH:i')) }}" class="w-full border rounded px-2 py-1"></label>
                        <label class="col-span-1">{{ __('Lokasi') }}
                            <select name="location_id" class="w-full border rounded px-2 py-1">
                                <option value="">{{ __('– tidak ada –') }}</option>
                                @foreach($locations as $loc)<option value="{{ $loc->id }}" @selected(old('location_id') == $loc->id)>{{ $loc->name }}</option>@endforeach
                            </select></label>
                        <label>{{ __('Lintang') }} <input name="latitude" value="{{ old('latitude') }}" placeholder="{{ __('opsional') }}" class="w-full border rounded px-2 py-1"></label>
                        <label>{{ __('Bujur') }} <input name="longitude" value="{{ old('longitude') }}" placeholder="{{ __('opsional') }}" class="w-full border rounded px-2 py-1"></label>
                        <label class="col-span-2">{{ __('ETA baru (opsional)') }}
                            <input type="datetime-local" name="estimated_arrival_at" value="{{ old('estimated_arrival_at') }}" class="w-full border rounded px-2 py-1"></label>
                        <label class="col-span-2">{{ __('Deskripsi') }}
                            <input name="description" value="{{ old('description') }}" class="w-full border rounded px-2 py-1"></label>
                        <button class="col-span-2 btn-grad text-white rounded py-2">{{ __('Tambah peristiwa') }}</button>
                    </form>
                @endif
            </div>

            @if($status !== App\Enums\ShipmentStatus::Cancelled)
            <div class="bg-white rounded-xl shadow-sm p-4">
                <h2 class="font-semibold mb-2">{{ __('Laporkan pengecualian') }}</h2>
                <form method="POST" action="{{ route('shipments.exceptions.store', $shipment) }}" class="grid grid-cols-2 gap-2 text-sm">
                    @csrf
                    <label>{{ __('Jenis') }}
                        <select name="type" class="w-full border rounded px-2 py-1">
                            @foreach(App\Enums\ExceptionType::cases() as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach
                        </select></label>
                    <label>{{ __('Tingkat') }}
                        <select name="severity" class="w-full border rounded px-2 py-1">
                            @foreach(App\Enums\Severity::cases() as $sv)<option value="{{ $sv->value }}">{{ $sv->label() }}</option>@endforeach
                        </select></label>
                    <label class="col-span-2">{{ __('Deskripsi') }} <input name="description" required class="w-full border rounded px-2 py-1"></label>
                    <button class="col-span-2 bg-rose-600 text-white rounded py-2 hover:bg-rose-700">{{ __('Laporkan pengecualian') }}</button>
                </form>
            </div>
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
@php
    $jsT = ['origin' => __('Asal'), 'destination' => __('Tujuan'), 'status' => __('Status'), 'time' => __('Waktu'), 'location' => __('Lokasi'), 'noPoints' => __('Belum ada posisi pelacakan – hanya menampilkan asal dan tujuan.'), 'mapFail' => __('Gagal memuat data peta. Silakan muat ulang halaman.'), 'wUnavail' => __('Cuaca tidak tersedia'), 'wUnknown' => __('kesalahan tidak diketahui'), 'wind' => __('angin'), 'rain' => __('hujan'), 'source' => __('sumber'), 'wDown' => __('Cuaca sedang tidak tersedia.'), 'kmh' => __('km/jam'), 'contrib' => __('kontributor')];
@endphp
<script>
(function () {
    const T = @json($jsT);
    // ---- show/hide the "new status" field depending on the event type -------
    const typeSel = document.getElementById('event_type'), statusRow = document.getElementById('statusRow');
    function toggleStatus() { if (typeSel && statusRow) statusRow.style.display = typeSel.value === 'STATUS_CHANGE' ? '' : 'none'; }
    if (typeSel) { typeSel.addEventListener('change', toggleStatus); toggleStatus(); }

    // ---- map (Leaflet + OpenStreetMap) ----------------------------------------
    const mapMsg = document.getElementById('mapMsg');
    const map = L.map('map').setView([10, 100], 3);
    cargoTiles(map);

    // Popups are built with DOM text (not innerHTML) so stored text can never inject HTML.
    function popup(title, lines) {
        const box = document.createElement('div');
        const b = document.createElement('strong'); b.textContent = title; box.appendChild(b);
        lines.forEach(t => { const p = document.createElement('div'); p.textContent = t; box.appendChild(p); });
        return box;
    }
    function dot(latlng, color, box) {
        return L.circleMarker(latlng, { radius: 8, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 }).bindPopup(box).addTo(map);
    }

    fetch("{{ route('shipments.map-data', $shipment) }}", { headers: { 'Accept': 'application/json' } })
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(d => {
            const o = [d.origin.lat, d.origin.lng], t = [d.destination.lat, d.destination.lng];
            const path = [o];
            dot(o, '#16a34a', popup(T.origin, [d.origin.name]));
            dot(t, '#dc2626', popup(T.destination, [d.destination.name]));
            d.points.forEach(p => {
                const ll = [p.lat, p.lng];
                path.push(ll);
                dot(ll, p.is_exception ? '#f97316' : '#2563eb', popup(p.type, [T.status + ': ' + p.status, T.time + ': ' + p.time, T.location + ': ' + p.location]));
            });
            L.polyline(path, { color: '#2563eb', weight: 3 }).addTo(map);
            L.polyline([path[path.length - 1], t], { color: '#94a3b8', weight: 2, dashArray: '6 8' }).addTo(map);
            map.fitBounds(L.latLngBounds([o, t, ...path]).pad(0.2));
            if (!d.points.length) mapMsg.textContent = T.noPoints;
        })
        .catch(() => { mapMsg.textContent = T.mapFail; });

    // ---- weather (external API; failure is shown, never crashes) ----------------
    const box = document.getElementById('weather');
    fetch("{{ route('shipments.weather', $shipment) }}", { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(w => {
            if (!w.available) { box.textContent = T.wUnavail + ': ' + (w.message || T.wUnknown); return; }
            const d = w.data;
            box.textContent = `${w.place}: ${d.condition}, ${d.temperature_c} °C, ${T.wind} ${d.wind_kmh} ${T.kmh}, ${T.rain} ${d.precipitation_mm} mm (${T.source}: ${d.source})`;
        })
        .catch(() => { box.textContent = T.wDown; });
})();
</script>
@endpush

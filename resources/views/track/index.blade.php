@extends('layouts.app')
@section('title', 'Lacak pengiriman')
@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@endpush

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="text-center mb-6">
        <a href="{{ url('/') }}" class="text-2xl font-bold">Cargo<span class="text-gold-500">Trace</span></a>
        <h1 class="text-xl font-semibold mt-2">{{ __('Portal Pelacakan Publik') }}</h1>
        <p class="text-sm text-slate-500">{{ __('Masukkan nomor pengiriman untuk melihat posisi dan statusnya. Tidak perlu login.') }}</p>
    </div>

    <form method="GET" action="{{ route('track') }}" class="bg-white rounded-xl shadow-sm p-4 flex gap-2">
        <input name="number" value="{{ $number }}" required maxlength="30" placeholder="{{ __('mis.') }} CT-20261121-ABCD" class="flex-1 border rounded-lg px-3 py-2">
        <button class="btn-grad text-white rounded-lg px-5 py-2">{{ __('Lacak') }}</button>
    </form>
    @error('number')<p class="text-sm text-rose-600 mt-2">{{ $message }}</p>@enderror

    @if($notFound)
        <div class="mt-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3">
            {!! __('Nomor :n tidak ditemukan. Periksa kembali penulisannya.', ['n' => '<strong>'.e($number).'</strong>']) !!}
        </div>
    @endif

    @if($shipment)
        <div class="mt-4 grid md:grid-cols-2 gap-4">
            <div class="bg-white rounded-xl shadow-sm p-4 text-sm">
                <p class="text-xs text-slate-400">{{ __('Nomor pengiriman') }}</p>
                <p class="text-lg font-bold">{{ $shipment->shipment_number }}</p>
                <div class="my-2 flex flex-wrap gap-2 items-center">
                    @include('partials.status-badge', ['status' => $shipment->current_status])
                    @include('partials.delay-badge', ['delay' => $delay])
                </div>
                <dl class="grid grid-cols-2 gap-y-1">
                    <dt class="text-slate-500">{{ __('Asal') }}</dt><dd>{{ $shipment->origin->name }}</dd>
                    <dt class="text-slate-500">{{ __('Tujuan') }}</dt><dd>{{ $shipment->destination->name }}</dd>
                    <dt class="text-slate-500">{{ __('Pengangkut') }}</dt><dd>{{ $shipment->carrier->name }}</dd>
                    <dt class="text-slate-500">{{ __('Estimasi tiba') }}</dt><dd>{{ $shipment->expected_arrival_at->format('d M Y H:i') }}</dd>
                    <dt class="text-slate-500">{{ __('Perkiraan (ETA)') }}</dt><dd class="font-medium">{{ $shipment->estimated_arrival_at->format('d M Y H:i') }}</dd>
                    @if($shipment->delivered_at)<dt class="text-slate-500">{{ __('Terkirim') }}</dt><dd>{{ $shipment->delivered_at->format('d M Y H:i') }}</dd>@endif
                </dl>
            </div>

            <div class="bg-white rounded-xl shadow-sm p-4">
                <h2 class="font-semibold mb-2">{{ __('Peta') }}</h2>
                <div id="map" class="h-64 rounded-lg z-0"></div>
                <p id="mapMsg" class="text-xs text-slate-500 mt-1"></p>
            </div>

            <div class="bg-white rounded-xl shadow-sm p-4 md:col-span-2">
                <h2 class="font-semibold mb-3">{{ __('Lini masa') }}</h2>
                <ol class="relative border-l-2 border-slate-200 ml-2 space-y-4">
                    @forelse($events->reverse() as $ev)
                        <li class="ml-4">
                            <span class="absolute -left-[7px] w-3 h-3 rounded-full {{ $ev->is_exception ? 'bg-orange-500' : 'bg-gold-500' }}"></span>
                            <p class="text-sm font-medium {{ $ev->is_exception ? 'text-orange-700' : '' }}">
                                {{ $ev->event_type->label() }}
                                @if($ev->event_type === App\Enums\EventType::StatusChange) → {{ $ev->status->label() }} @endif
                            </p>
                            <p class="text-xs text-slate-500">{{ $ev->occurred_at->format('d M Y H:i') }}@if($ev->location_name) · {{ $ev->location_name }}@endif</p>
                        </li>
                    @empty
                        <li class="ml-4 text-sm text-slate-400">{{ __('Belum ada peristiwa pelacakan.') }}</li>
                    @endforelse
                </ol>
            </div>
        </div>
    @endif

    <p class="text-center text-sm mt-6"><a class="underline text-gold-700" href="{{ route('login') }}">{{ __('← Masuk ke akun') }}</a></p>
</div>
@endsection

@if($shipment)
@push('scripts')
@php
    $jsT = ['origin' => __('Asal'), 'destination' => __('Tujuan'), 'noPoints' => __('Belum ada posisi pelacakan – hanya menampilkan asal dan tujuan.'), 'mapFail' => __('Gagal memuat peta.')];
@endphp
<script>
(function () {
    const T = @json($jsT);
    const map = L.map('map').setView([10, 100], 2);
    cargoTiles(map);
    function dot(latlng, color, title, lines) {
        const box = document.createElement('div');
        const b = document.createElement('strong'); b.textContent = title; box.appendChild(b);
        lines.forEach(t => { const p = document.createElement('div'); p.textContent = t; box.appendChild(p); });
        return L.circleMarker(latlng, { radius: 8, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 }).bindPopup(box).addTo(map);
    }
    (async () => {
        const msg = document.getElementById('mapMsg');
        try {
            const res = await fetch("{{ route('track.map', $shipment->shipment_number) }}", { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = await res.json();
            const o = [d.origin.lat, d.origin.lng], t = [d.destination.lat, d.destination.lng], path = [o];
            dot(o, '#16a34a', T.origin, [d.origin.name]);
            dot(t, '#dc2626', T.destination, [d.destination.name]);
            d.points.forEach(p => { const ll = [p.lat, p.lng]; path.push(ll); dot(ll, p.is_exception ? '#f97316' : '#0ea5e9', p.type, [p.status, p.time, p.location]); });
            L.polyline(path, { color: '#2563eb', weight: 3 }).addTo(map);
            L.polyline([path[path.length - 1], t], { color: '#94a3b8', weight: 2, dashArray: '6 8' }).addTo(map);
            map.fitBounds(L.latLngBounds([o, t, ...path]).pad(0.2));
            if (!d.points.length) msg.textContent = T.noPoints;
        } catch (e) { msg.textContent = T.mapFail; }
    })();
})();
</script>
@endpush
@endif

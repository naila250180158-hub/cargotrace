@extends('layouts.app')
@section('title', 'Pelacak langsung')
@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <style>
        .ship-pin { background: #b8902f; border: 2px solid #fff; border-radius: 9999px; box-shadow: 0 1px 4px rgba(0,0,0,.4); display: flex; align-items: center; justify-content: center; }
        .ship-pin.late { background: #dc2626; }
        .ship-pin.sel { box-shadow: 0 0 0 4px rgba(184,144,47,.55), 0 1px 4px rgba(0,0,0,.4); }
        .end-pin { width: 14px; height: 14px; border-radius: 9999px; border: 2px solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,.5); }
    </style>
@endpush

@section('content')
<div class="rounded-xl bg-white shadow-sm overflow-hidden">
    <div class="flex flex-wrap items-center gap-3 px-4 py-3 border-b head-grad text-white">
        <div class="min-w-0">
            <p class="text-xs uppercase tracking-wider text-gold-300">{{ __('Pelacak langsung') }}</p>
            <h2 class="font-semibold">{{ __('Peta rute kargo global') }}</h2>
            <p id="selInfo" class="text-xs text-slate-300">{{ __('Garis tipis = jejak yang sudah ditempuh. Klik kapal untuk melihat rute lengkap (asal, tujuan, sisa perjalanan).') }}</p>
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-3 text-xs">
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#16a34a"></i> {{ __('Asal') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#dc2626"></i> {{ __('Tujuan') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#b8902f"></i> {{ __('Posisi kapal') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#dc2626;border-color:#fbbf24"></i> {{ __('Terlambat') }}</span>
        </div>
    </div>
    <div class="grid lg:grid-cols-4">
        <div class="lg:col-span-3 p-2"><div id="liveMap" class="rounded-lg z-0" style="height: 70vh"></div></div>
        <div class="p-4 text-sm overflow-y-auto border-t lg:border-t-0 lg:border-l" style="max-height: 70vh">
            <h3 class="font-semibold mb-2">{{ __('Daftar kargo') }} <span id="count" class="text-slate-400 font-normal"></span></h3>
            <ul id="list" class="space-y-2"></ul>
            <p id="msg" class="text-slate-500"></p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    $jsT = ['sailing' => __('Sedang dalam pelayaran'), 'carrier' => __('Pengangkut'), 'position' => __('Posisi'), 'late' => __('Terlambat'), 'onTime' => __('Tepat waktu'), 'origin' => __('Asal'), 'destination' => __('Tujuan'), 'hint' => __('Garis tipis = jejak yang sudah ditempuh. Klik kapal untuk melihat rute lengkap (asal, tujuan, sisa perjalanan).'), 'none' => __('Belum ada kargo yang sedang berjalan.'), 'fail' => __('Gagal memuat data.')];
@endphp
<script>
(function () {
    const T = @json($jsT);
    const map = L.map('liveMap').setView([20, 60], 2);
    cargoTiles(map);
    const allRoutes = L.layerGroup().addTo(map);
    const shipsLayer = L.layerGroup().addTo(map);
    const routeLayer = L.layerGroup().addTo(map);
    const SHIP_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M3 17l1.6 3.2c.3.5.8.8 1.4.8h12c.6 0 1.1-.3 1.4-.8L21 17H3zM11 3v8H6l-2 4h16l-2-4h-5V8h3V6h-3V3z"/></svg>';
    let data = [], selected = null, fitted = false;

    const pin = (color) => L.divIcon({ className: '', html: '<i class="end-pin" style="display:block;background:' + color + '"></i>', iconSize: [14, 14], iconAnchor: [7, 7] });
    const shipIcon = (p, sel) => L.divIcon({ className: '', html: '<div class="ship-pin' + (p.delayed ? ' late' : '') + (sel ? ' sel' : '') + '" style="width:30px;height:30px">' + SHIP_SVG + '</div>', iconSize: [30, 30], iconAnchor: [15, 15] });

    function popup(p) {
        const box = document.createElement('div');
        const a = document.createElement('a'); a.href = p.url; a.textContent = p.number; a.style.fontWeight = '600'; box.appendChild(a);
        [T.sailing, p.route, T.carrier + ': ' + p.carrier, T.position + ': ' + p.place, 'ETA: ' + (p.eta || '–'), p.delayed ? T.late : T.onTime]
            .forEach(t => { const l = document.createElement('div'); l.textContent = t; box.appendChild(l); });
        return box;
    }

    function drawSelected() {
        routeLayer.clearLayers();
        const info = document.getElementById('selInfo');
        const p = data.find(x => x.id === selected);
        if (!p) { info.textContent = T.hint; return; }
        const o = [p.origin.lat, p.origin.lng], d = [p.destination.lat, p.destination.lng], v = [p.lat, p.lng];
        L.polyline([o, v], { color: '#b8902f', weight: 4 }).addTo(routeLayer);
        L.polyline([v, d], { color: '#64748b', weight: 3, dashArray: '8 8' }).addTo(routeLayer);
        L.marker(o, { icon: pin('#16a34a') }).bindTooltip(T.origin + ': ' + p.origin.name).addTo(routeLayer);
        L.marker(d, { icon: pin('#dc2626') }).bindTooltip(T.destination + ': ' + p.destination.name).addTo(routeLayer);
        info.textContent = p.number + ' · ' + p.route + ' · posisi: ' + p.place;
        map.fitBounds([o, v, d], { padding: [40, 40], maxZoom: 5 });
    }

    function select(id) { selected = id; render(); drawSelected(); }

    function render() {
        const list = document.getElementById('list'), msg = document.getElementById('msg');
        shipsLayer.clearLayers(); allRoutes.clearLayers(); list.replaceChildren(); msg.textContent = '';
        document.getElementById('count').textContent = '(' + data.length + ')';
        if (!data.length) { msg.textContent = T.none; return; }
        data.forEach(p => {
            const o = [p.origin.lat, p.origin.lng], d = [p.destination.lat, p.destination.lng], v = [p.lat, p.lng];
            const col = p.delayed ? '#dc2626' : '#b8902f';
            if (!selected || p.id === selected) {
                L.polyline([o, v], { color: col, weight: selected ? 4 : 2, opacity: selected ? .9 : .35 }).addTo(allRoutes);
            }
            const m = L.marker([p.lat, p.lng], { icon: shipIcon(p, p.id === selected), title: p.number }).bindPopup(popup(p)).addTo(shipsLayer);
            m.on('click', () => select(p.id));
            const li = document.createElement('li');
            const btn = document.createElement('button'); btn.type = 'button';
            btn.className = 'text-left w-full border rounded-lg px-3 py-2 hover:bg-slate-50' + (p.id === selected ? ' ring-2 ring-gold-400' : '');
            const n = document.createElement('div'); n.className = 'font-medium'; n.textContent = p.number;
            const r = document.createElement('div'); r.className = 'text-xs text-slate-500'; r.textContent = p.route;
            const s = document.createElement('div'); s.className = 'text-xs ' + (p.delayed ? 'text-rose-600' : 'text-emerald-600'); s.textContent = p.delayed ? T.late : T.onTime;
            btn.append(n, r, s);
            btn.onclick = () => { select(p.id); m.openPopup(); };
            li.appendChild(btn); list.appendChild(li);
        });
    }

    async function load() {
        try {
            const res = await fetch("{{ route('dashboard.map') }}", { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            data = (await res.json()).points;
            if (selected && !data.some(x => x.id === selected)) selected = null;
            render();
            if (!fitted && data.length) { map.fitBounds(data.flatMap(p => [[p.lat, p.lng], [p.origin.lat, p.origin.lng], [p.destination.lat, p.destination.lng]]), { padding: [30, 30], maxZoom: 4 }); fitted = true; }
        } catch (e) { document.getElementById('msg').textContent = T.fail; }
    }
    load();
    setInterval(load, 30000);
})();
</script>
@endpush

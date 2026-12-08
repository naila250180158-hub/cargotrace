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
            .map-label { background: #0d0d0f; color: #fff; border: 1px solid #d8b45a; border-radius: 6px; padding: 3px 8px; font-size: 12px; font-weight: 600; box-shadow: 0 2px 6px rgba(0,0,0,.35); }
        .map-label.origin { border-color: #16a34a; }
        .map-label.dest { border-color: #dc2626; }
        .leaflet-tooltip-top.map-label:before { border-top-color: #0d0d0f; }
            #btnFocus, #btnFull { background: transparent; color: #fff; }
        #btnFocus.on, #btnFull.on { background: #b8902f; }
        .pin-drop { filter: drop-shadow(0 2px 3px rgba(0,0,0,.45)); }
        .ship-ring { background:#fff; border:3px solid #b8902f; border-radius:9999px; display:flex; align-items:center; justify-content:center; box-shadow:0 0 0 6px rgba(184,144,47,.25), 0 2px 6px rgba(0,0,0,.4); }
        .ship-ring.late { border-color:#dc2626; box-shadow:0 0 0 6px rgba(220,38,38,.25), 0 2px 6px rgba(0,0,0,.4); }
    </style>
@endpush

@section('content')
<div class="rounded-xl bg-white shadow-sm overflow-hidden">
    <div class="flex flex-wrap items-center gap-3 px-4 py-3 border-b head-grad text-white">
        <div class="min-w-0">
            <p class="text-xs uppercase tracking-wider text-gold-300">{{ __('Pelacak langsung') }}</p>
            <h2 class="font-semibold">{{ __('Peta rute kargo global') }}</h2>
            <p id="selInfo" class="text-xs text-slate-300">{{ __('Peta menampilkan satu kargo. Pilih kargo lain dari daftar di sisi kanan.') }}</p>
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-3 text-xs">
            <div class="inline-flex rounded-lg overflow-hidden border border-gold-400/60">
                <button type="button" id="btnFocus" class="px-3 py-1.5 font-semibold">{{ __('Fokus kapal') }}</button>
                <button type="button" id="btnFull" class="px-3 py-1.5 font-semibold">{{ __('Seluruh rute') }}</button>
            </div>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#16a34a"></i> {{ __('Asal') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#dc2626"></i> {{ __('Tujuan') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#b8902f"></i> {{ __('Posisi kapal') }}</span>
            <span class="flex items-center gap-1"><i class="end-pin" style="background:#dc2626;border-color:#fbbf24"></i> {{ __('Terlambat') }}</span>
        </div>
    </div>
    <div class="grid lg:grid-cols-4">
        <div class="lg:col-span-3 p-2"><div id="liveMap" class="rounded-lg z-0" style="height: 70vh"></div></div>
        <div class="p-4 text-sm overflow-y-auto border-t lg:border-t-0 lg:border-l" style="max-height: 70vh">
            <div id="infoCard" class="rounded-xl border border-gold-200 bg-gold-50 p-3 mb-4 text-xs hidden"></div>
            <h3 class="font-semibold mb-2">{{ __('Daftar kargo') }} <span id="count" class="text-slate-400 font-normal"></span></h3>
            <ul id="list" class="space-y-2"></ul>
            <p id="msg" class="text-slate-500"></p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    $jsT = ['sailing' => __('Sedang dalam pelayaran'), 'carrier' => __('Pengangkut'), 'position' => __('Posisi'), 'late' => __('Terlambat'), 'onTime' => __('Tepat waktu'), 'origin' => __('Asal'), 'destination' => __('Tujuan'), 'hint' => __('Peta menampilkan satu kargo. Pilih kargo lain dari daftar di sisi kanan.'), 'none' => __('Belum ada kargo yang sedang berjalan.'), 'fail' => __('Gagal memuat data.'), 'info' => __('Info pengiriman'), 'from' => __('Asal'), 'to' => __('Tujuan'), 'eta' => __('Estimasi tiba'), 'status' => __('Status')];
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
    const km = (a, b) => { const r = Math.PI / 180, dLa = (b.lat - a.lat) * r, dLn = (b.lng - a.lng) * r; const h = Math.sin(dLa / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLn / 2) ** 2; return 12742 * Math.asin(Math.sqrt(h)); };
    const byRoute = (pts) => pts.slice().sort((x, y) => km(x.origin, x.destination) - km(y.origin, y.destination));
    let data = [], selected = null, fitted = false, mode = 'focus';

    const drop = (color) => L.divIcon({ className: '', html: '<svg class="pin-drop" width="34" height="46" viewBox="0 0 34 46"><path d="M17 1C8 1 1 8 1 17c0 12 16 28 16 28s16-16 16-28C33 8 26 1 17 1z" fill="' + color + '" stroke="#fff" stroke-width="2"/><circle cx="17" cy="17" r="6" fill="#fff"/></svg>', iconSize: [34, 46], iconAnchor: [17, 45] });
    const pin = drop;
    const SHIP_GOLD = '<svg width="24" height="24" viewBox="0 0 24 24" fill="#b8902f" aria-hidden="true"><path d="M3 17l1.6 3.2c.3.5.8.8 1.4.8h12c.6 0 1.1-.3 1.4-.8L21 17H3zM11 3v8H6l-2 4h16l-2-4h-5V8h3V6h-3V3z"/></svg>';
    const shipIcon = (p, sel) => L.divIcon({ className: '', html: '<div class="ship-ring' + (p.delayed ? ' late' : '') + '" style="width:44px;height:44px">' + SHIP_GOLD + '</div>', iconSize: [44, 44], iconAnchor: [22, 22] });

    function popup(p) {
        const box = document.createElement('div');
        const a = document.createElement('a'); a.href = p.url; a.textContent = p.number; a.style.fontWeight = '600'; box.appendChild(a);
        [T.sailing, p.route, T.carrier + ': ' + p.carrier, T.position + ': ' + p.place, 'ETA: ' + (p.eta || '–'), p.delayed ? T.late : T.onTime]
            .forEach(t => { const l = document.createElement('div'); l.textContent = t; box.appendChild(l); });
        return box;
    }

    function drawSelected(fit = true) {
        routeLayer.clearLayers();
        const info = document.getElementById('selInfo');
        const p = data.find(x => x.id === selected);
        if (!p) { info.textContent = T.hint; return; }
        const o = [p.origin.lat, p.origin.lng], d = [p.destination.lat, p.destination.lng], v = [p.lat, p.lng];
        L.polyline([o, v], { color: '#b8902f', weight: 4 }).addTo(routeLayer);
        L.polyline([v, d], { color: '#64748b', weight: 3, dashArray: '8 8' }).addTo(routeLayer);
        L.marker(o, { icon: pin('#16a34a') }).bindTooltip(T.origin + ': ' + p.origin.name, { permanent: true, direction: 'top', offset: [0, -46], className: 'map-label origin' }).addTo(routeLayer);
        L.marker(d, { icon: pin('#dc2626') }).bindTooltip(T.destination + ': ' + p.destination.name, { permanent: true, direction: 'top', offset: [0, -46], className: 'map-label dest' }).addTo(routeLayer);
        info.textContent = p.number + ' · ' + p.route + ' · posisi: ' + p.place;
        if (fit) { if (mode === 'focus') map.setView(v, 6); else map.fitBounds([o, v, d], { padding: [60, 60], maxZoom: 5 }); }
        document.getElementById('btnFocus').classList.toggle('on', mode === 'focus');
        document.getElementById('btnFull').classList.toggle('on', mode === 'full');
        const ic = document.getElementById('infoCard'); ic.classList.remove('hidden'); ic.replaceChildren();
        const hd = document.createElement('div'); hd.className = 'font-semibold text-sm mb-2'; hd.textContent = T.info + ' · ' + p.number; ic.appendChild(hd);
        [[T.from, p.origin.name], [T.to, p.destination.name], [T.position, p.place], [T.eta, p.eta || '–'], [T.carrier, p.carrier], [T.status, p.delayed ? T.late : T.onTime]].forEach(([k, val]) => {
            const row = document.createElement('div'); row.className = 'flex justify-between gap-3 py-0.5';
            const a = document.createElement('span'); a.className = 'text-slate-500'; a.textContent = k;
            const b = document.createElement('span'); b.className = 'font-medium text-right'; b.textContent = val;
            row.append(a, b); ic.appendChild(row);
        });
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
            let m = { openPopup() {} };
            if (p.id === selected) {
                m = L.marker([p.lat, p.lng], { icon: shipIcon(p, true), title: p.number }).bindPopup(popup(p))
                    .bindTooltip(p.number + ' · ' + p.place, { permanent: true, direction: 'right', offset: [22, 0], className: 'map-label' })
                    .addTo(shipsLayer);
            }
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
            data = byRoute((await res.json()).points);
            if (selected && !data.some(x => x.id === selected)) selected = null;
            if (!selected && data.length) selected = data[0].id;
            render();
            if (!fitted && data.length) { drawSelected(); fitted = true; } else { drawSelected(false); }
        } catch (e) { document.getElementById('msg').textContent = T.fail; }
    }
    document.getElementById('btnFocus').onclick = () => { mode = 'focus'; drawSelected(); };
    document.getElementById('btnFull').onclick = () => { mode = 'full'; drawSelected(); };
    load();
    setInterval(load, 30000);
})();
</script>
@endpush

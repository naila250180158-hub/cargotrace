@extends('layouts.app')
@section('title', 'Dasbor')
@push('head')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@endpush

@section('content')
<div class="rounded-2xl head-grad p-6 mb-5 flex flex-wrap items-center justify-between gap-3" style="color:#f3e6c4">
    <div>
        <p class="text-xs uppercase tracking-[0.25em]" style="color:#d8b45a">{{ __('Pusat komando') }} · {{ auth()->user()->role->label() }}</p>
        <h2 class="text-2xl font-semibold">{{ __('Selamat datang') }}, {{ auth()->user()->name }}</h2>
        <p class="text-sm opacity-80">{{ __('Pantau posisi, keterlambatan, dan pengecualian pengiriman internasional dalam satu tempat.') }}</p>
    </div>
    <div class="flex gap-2">
        @can('access-backoffice')<a href="{{ route('shipments.create') }}" class="btn-grad text-white rounded-lg px-5 py-2 text-sm font-semibold">+ {{ __('Pengiriman baru') }}</a>@endcan
        <a href="{{ route('live') }}" class="border border-white/30 hover:bg-white/10 rounded-lg px-5 py-2 text-sm">{{ __('Buka pelacak langsung') }}</a>
    </div>
</div>
@php $g = $summary['group']; @endphp
<div class="flex flex-wrap items-end justify-between gap-2 mb-4">
    <div>
        <p class="text-sm text-slate-500">
            @if(auth()->user()->isCustomer()) {{ __('Pengiriman Anda') }} @else {{ __('Ringkasan operasional') }} @endif
            · {{ __('langsung dari database') }}
        </p>
    </div>
    @unless(auth()->user()->isCustomer())
        <p class="text-xs bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-3 py-1.5">
            {{ $g['name'] }} · {{ $g['route'] }} · {{ __('keterlambatan HIGH di atas :h h', ['h' => config('cargotrace.delay.high_threshold_hours')]) }} · {{ __('pengecualian utama') }} {{ str_replace('_', ' ', $g['main_exception']) }}
        </p>
    @endunless
</div>

<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-6" id="cards">
    @foreach([
        ['Total pengiriman', $summary['total_shipments'], 'text-slate-900'],
        ['Dalam perjalanan', $summary['in_transit'], 'text-gold-600'],
        ['Terkirim', $summary['delivered'], 'text-emerald-600'],
        ['Terlambat', $summary['delayed'], 'text-rose-600'],
        ['Pengecualian terbuka', $summary['open_exceptions'], 'text-orange-600'],
        ['Tingkat keterlambatan', $summary['delay_rate'].'%', 'text-rose-600'],
    ] as [$label, $value, $color])
        <div class="bg-white rounded-xl shadow-sm p-4">
            <p class="text-xs uppercase tracking-wide text-slate-500">{{ __($label) }}</p>
            <p class="text-3xl font-bold {{ $color }}">{{ $value }}</p>
        </div>
    @endforeach
</div>

@php $kpi = $summary['kpi']; @endphp
<div class="grid md:grid-cols-4 gap-3 mb-6">
    @foreach([
        ['on_time_delivery_rate', 'Tingkat pengiriman tepat waktu', $kpi['on_time_delivery_rate'] !== null ? $kpi['on_time_delivery_rate'].'%' : 'n/a'],
        ['average_delay_hours', 'Rata-rata keterlambatan (kiriman telat)', $kpi['average_delay_hours'] !== null ? $kpi['average_delay_hours'].' h' : 'n/a'],
        ['exception_resolution_hours', 'Rata-rata waktu penyelesaian', $kpi['exception_resolution_hours'] !== null ? $kpi['exception_resolution_hours'].' h' : 'n/a'],
    ] as [$key, $label, $value])
        <div class="rounded-xl p-4 {{ $g['kpi'] === $key ? 'bg-gold-100 ring-2 ring-gold-400' : 'bg-white shadow-sm' }}">
            <p class="text-xs uppercase tracking-wide text-slate-500">{{ __($label) }} @if($g['kpi'] === $key)<span class="ml-1 text-gold-700">★ {{ __('KPI kelompok') }}</span>@endif</p>
            <p class="text-2xl font-bold">{{ $value }}</p>
        </div>
    @endforeach
    <div class="bg-white rounded-xl shadow-sm p-4">
        <p class="text-xs uppercase tracking-wide text-slate-500">{{ __('Tingkat pengecualian') }}</p>
        <p class="text-2xl font-bold">{{ $summary['exception_rate'] }}%</p>
        <p class="text-xs text-slate-400">{{ __('pengiriman dengan ≥ 1 pengecualian') }}</p>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm p-4">
        <h2 class="font-semibold">{{ __('Pengiriman per status') }}</h2>
        <p class="text-xs text-slate-400 mb-2">{{ __('Ringkasan semua pengiriman') }}</p>
        <div class="h-64"><canvas id="statusChart"></canvas></div>
    </div>
    <div class="bg-white rounded-xl shadow-sm p-4">
        <h2 class="font-semibold">{{ __('Pengiriman per pengangkut') }}</h2>
        <p class="text-xs text-slate-400 mb-2">{{ __('Pembagian jumlah pengiriman') }}</p>
        <div class="h-64"><canvas id="carrierChart"></canvas></div>
    </div>
    <div class="bg-white rounded-xl shadow-sm p-4">
        <h2 class="font-semibold">{{ __('Peta pengiriman') }}</h2>
        <p class="text-xs text-slate-400 mb-2">{{ __('Posisi terakhir kargo yang sedang berjalan') }}</p>
        <select id="dashSel" class="w-full border rounded-lg px-2 py-1.5 text-sm mb-2"></select>
        <div id="dashMap" class="h-72 rounded-lg z-0"></div>
        <p id="dashMapMsg" class="text-xs text-slate-500 mt-1"></p>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-4 overflow-x-auto">
        <div class="flex justify-between mb-2">
            <h2 class="font-semibold">{{ __('Pengiriman terbaru') }}</h2>
            <a class="text-sm text-gold-600 underline" href="{{ route('shipments.index') }}">{{ __('Lihat semua') }}</a>
        </div>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-1">{{ __('Nomor') }}</th><th>{{ __('Rute') }}</th><th>{{ __('Status') }}</th><th>ETA</th></tr></thead>
            <tbody>
            @forelse($recent as $s)
                <tr class="border-b last:border-0">
                    <td class="py-2"><a class="text-gold-700 font-medium underline" href="{{ route('shipments.show', $s) }}">{{ $s->shipment_number }}</a></td>
                    <td>{{ $s->origin->code }} → {{ $s->destination->code }}</td>
                    <td>@include('partials.status-badge', ['status' => $s->current_status])</td>
                    <td>{{ $s->estimated_arrival_at->format('d M H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-slate-400">{{ __('Belum ada pengiriman.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-4">
        <h2 class="font-semibold mb-2">{{ __('Pengecualian terbuka') }}</h2>
        @forelse($openExceptions as $e)
            <a href="{{ route('shipments.show', $e->shipment_id) }}" class="block border-b last:border-0 py-2 hover:bg-slate-50">
                <p class="text-sm font-medium">{{ $e->type->label() }}
                    <span class="ml-1 px-1.5 py-0.5 rounded text-xs {{ $e->severity->color() }}">{{ $e->severity->label() }}</span></p>
                <p class="text-xs text-slate-500">{{ $e->shipment->shipment_number }} · {{ $e->status->label() }} · {{ $e->detected_at->diffForHumans() }}</p>
            </a>
        @empty
            <p class="text-sm text-slate-400 py-4">{{ __('Tidak ada pengecualian terbuka') }} 🎉</p>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
@php
    $jsT = [
        'shipments' => __('Pengiriman'),
        'chartFail' => __('Gagal memuat data grafik'),
        'noCargo' => __('Belum ada kargo yang sedang berjalan.'),
        'position' => __('Posisi'),
        'late' => __('Terlambat'),
        'onTime' => __('Tepat waktu'),
        'mapFail' => __('Gagal memuat peta.'),
        'count' => __(':n kargo dalam perjalanan (merah = terlambat).'),
        'origin' => __('Asal'),
        'destination' => __('Tujuan'),
    ];
@endphp
<script>
(function () {
    const T = @json($jsT);
    const palette = ['#b8902f', '#0d0d0f', '#d8b45a', '#6b7280', '#ef4444', '#a8a29a', '#8f6f22'];
    let statusChart, carrierChart;

    function draw(data) {
        const statusLabels = Object.keys(data.by_status);
        const carrierLabels = Object.keys(data.by_carrier);

        statusChart = statusChart || new Chart(document.getElementById('statusChart'), {
            type: 'bar',
            data: { labels: [], datasets: [{ label: T.shipments, data: [], backgroundColor: palette }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
        });
        statusChart.data.labels = statusLabels;
        statusChart.data.datasets[0].data = Object.values(data.by_status);
        statusChart.update();

        carrierChart = carrierChart || new Chart(document.getElementById('carrierChart'), {
            type: 'doughnut',
            data: { labels: [], datasets: [{ data: [], backgroundColor: palette }] },
            options: { maintainAspectRatio: false, plugins: { legend: { position: 'right' } } },
        });
        carrierChart.data.labels = carrierLabels;
        carrierChart.data.datasets[0].data = Object.values(data.by_carrier);
        carrierChart.update();
    }

    async function load() {
        try {
            const res = await fetch("{{ route('dashboard.data') }}", { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            draw(await res.json());
        } catch (e) {
            console.error(T.chartFail, e);
        }
    }

    // ---- map of shipments in transit (Leaflet + OpenStreetMap) ----
    const dashMap = L.map('dashMap').setView([20, 60], 2);
    cargoTiles(dashMap);

    const SHIP = '<svg width="22" height="22" viewBox="0 0 24 24" fill="#b8902f" aria-hidden="true"><path d="M3 17l1.6 3.2c.3.5.8.8 1.4.8h12c.6 0 1.1-.3 1.4-.8L21 17H3zM11 3v8H6l-2 4h16l-2-4h-5V8h3V6h-3V3z"/></svg>';
    const dropIcon = (c) => L.divIcon({ className: '', html: '<svg width="30" height="40" viewBox="0 0 34 46" style="filter:drop-shadow(0 2px 3px rgba(0,0,0,.45))"><path d="M17 1C8 1 1 8 1 17c0 12 16 28 16 28s16-16 16-28C33 8 26 1 17 1z" fill="' + c + '" stroke="#fff" stroke-width="2"/><circle cx="17" cy="17" r="6" fill="#fff"/></svg>', iconSize: [30, 40], iconAnchor: [15, 39] });
    const shipIc = (late) => L.divIcon({ className: '', html: '<div style="width:40px;height:40px;background:#fff;border:3px solid ' + (late ? '#dc2626' : '#b8902f') + ';border-radius:9999px;display:flex;align-items:center;justify-content:center;box-shadow:0 0 0 6px ' + (late ? 'rgba(220,38,38,.25)' : 'rgba(184,144,47,.25)') + ',0 2px 6px rgba(0,0,0,.4)">' + SHIP + '</div>', iconSize: [40, 40], iconAnchor: [20, 20] });
    const dashLayer = L.layerGroup().addTo(dashMap);
    let mapData = [], dashSel = null;
    const km = (a, b) => { const r = Math.PI / 180, dLa = (b.lat - a.lat) * r, dLn = (b.lng - a.lng) * r; const h = Math.sin(dLa / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLn / 2) ** 2; return 12742 * Math.asin(Math.sqrt(h)); };
    const byRoute = (pts) => pts.slice().sort((x, y) => km(x.origin, x.destination) - km(y.origin, y.destination));


    function drawDash() {
        dashLayer.clearLayers();
        const p = mapData.find(x => String(x.id) === String(dashSel)) || mapData[0];
        if (!p) return;
        const o = [p.origin.lat, p.origin.lng], d = [p.destination.lat, p.destination.lng], v = [p.lat, p.lng];
        L.polyline([o, v], { color: '#b8902f', weight: 4 }).addTo(dashLayer);
        L.polyline([v, d], { color: '#64748b', weight: 3, dashArray: '8 8' }).addTo(dashLayer);
        L.marker(o, { icon: dropIcon('#16a34a') }).bindTooltip(T.origin + ': ' + p.origin.name, { permanent: true, direction: 'top', offset: [0, -40], className: 'map-label origin' }).addTo(dashLayer);
        L.marker(d, { icon: dropIcon('#dc2626') }).bindTooltip(T.destination + ': ' + p.destination.name, { permanent: true, direction: 'top', offset: [0, -40], className: 'map-label dest' }).addTo(dashLayer);
        const box = document.createElement('div');
        const a = document.createElement('a'); a.href = p.url; a.textContent = p.number; a.style.fontWeight = '600'; box.appendChild(a);
        [p.route, T.position + ': ' + p.place, p.delayed ? T.late : T.onTime].forEach(t => { const line = document.createElement('div'); line.textContent = t; box.appendChild(line); });
        L.marker(v, { icon: shipIc(p.delayed) }).bindPopup(box).bindTooltip(p.number + ' · ' + p.place, { permanent: true, direction: 'right', offset: [24, 0], className: 'map-label' }).addTo(dashLayer);
        dashMap.setView(v, 5);
    }

    async function loadMap() {
        const msg = document.getElementById('dashMapMsg'), sel = document.getElementById('dashSel');
        try {
            const res = await fetch("{{ route('dashboard.map') }}", { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data.points.length) { msg.textContent = T.noCargo; sel.hidden = true; return; }
            mapData = byRoute(data.points);
            if (!dashSel || !mapData.some(x => String(x.id) === String(dashSel))) dashSel = mapData[0].id;
            sel.replaceChildren();
            mapData.forEach(p => { const op = document.createElement('option'); op.value = p.id; op.textContent = p.number + ' · ' + p.route; sel.appendChild(op); });
            sel.value = dashSel;
            sel.onchange = () => { dashSel = sel.value; drawDash(); };
            drawDash();
            msg.textContent = T.count.replace(':n', data.points.length);
        } catch (e) {
            msg.textContent = T.mapFail;
        }
    }

    load();
    loadMap();
    setInterval(load, 30000); // charts refresh from the database every 30 s
})();
</script>
@endpush

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __($__env->yieldContent('title') ?: 'CargoTrace') }} · CargoTrace</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { gold: {
            50: '#faf5e6', 100: '#f3e6c4', 200: '#ead59b', 300: '#e0c277', 400: '#d8b45a',
            500: '#c9a043', 600: '#b8902f', 700: '#8f6f22', 800: '#6b5319', 900: '#4a3a12' } } } } };
    </script>
    <style>
        h1, h2, h3 { font-family: Georgia, 'Times New Roman', serif; }
        .side-dark { background: #0d0d0f; }
        .head-grad { background: linear-gradient(120deg, #0d0d0f, #2a2418); }
        .btn-grad { background: #b8902f; }
        .btn-grad:hover { background: #8f6f22; }
    </style>
        <style>
        .map-label { background: #0d0d0f; color: #fff; border: 1px solid #d8b45a; border-radius: 6px; padding: 3px 8px; font-size: 12px; font-weight: 600; box-shadow: 0 2px 6px rgba(0,0,0,.35); }
        .map-label.origin { border-color: #16a34a; }
        .map-label.dest { border-color: #dc2626; }
    </style>
    @stack('head')
    <script>
        // Base map: standard OpenStreetMap tiles (free, no API key).
        window.cargoTiles = function (map) {
            return L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            }).addTo(map);
        };
    </script>

</head>
<body class="bg-slate-100 text-slate-800 min-h-screen" style="background:#f6f4ef">
@auth
    @php
        $unread = auth()->user()->unreadNotifications()->count();
        $groups = [
            'Ringkasan' => [
                ['dashboard', 'Dasbor', '▦', true],
                ['live', 'Pelacak langsung', '🛰', true],
                ['notifications.index', 'Notifikasi', '🔔', true],
            ],
            'Logistik' => [
                ['shipments.index', 'Pengiriman', '📦', true],
                ['shipments.create', 'Pengiriman baru', '＋', auth()->user()->can('access-backoffice')],
            ],
            'Data induk' => [
                ['carriers.index', 'Pengangkut', '🚢', auth()->user()->isAdmin()],
                ['locations.index', 'Lokasi', '📍', auth()->user()->isAdmin()],
                ['users.index', 'Pengguna', '👥', auth()->user()->isAdmin()],
                ['audit.index', 'Log audit', '🧾', auth()->user()->isAdmin()],
            ],
        ];
    @endphp
    <div class="md:flex min-h-screen">
        <aside class="md:w-64 md:shrink-0 side-dark text-stone-400 md:min-h-screen flex flex-col md:sticky md:top-0 md:h-screen md:overflow-y-auto">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-5 py-5">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center text-lg" style="background:#d8b45a;color:#0d0d0f">🚢</span>
                <span class="leading-tight">
                    <span class="block font-bold text-lg text-gold-400" style="font-family:Georgia,serif">CargoTrace</span>
                    <span class="block text-[11px] tracking-wide text-stone-500">{{ __('Pantau kargo dunia') }}</span>
                </span>
            </a>
            <nav class="px-3 pb-3 flex-1">
                @foreach($groups as $title => $items)
                    @php
                        $visible = collect($items)->filter(fn ($i) => $i[3]);
                    @endphp
                    @if($visible->isNotEmpty())
                        <p class="px-3 pt-4 pb-1 text-[10px] uppercase tracking-[0.2em] text-stone-600">{{ __($title) }}</p>
                        @foreach($visible as [$route, $label, $icon, $show])
                            @php
                                $active = match ($route) {
                                    'shipments.create' => request()->routeIs('shipments.create'),
                                    'shipments.index' => request()->routeIs('shipments*') && ! request()->routeIs('shipments.create'),
                                    default => request()->routeIs(explode('.', $route)[0].'*'),
                                };
                            @endphp
                            <a href="{{ route($route) }}"
                               class="flex items-center gap-3 rounded-lg px-3 py-2 mb-0.5 text-sm {{ $active ? 'text-gold-300 font-semibold' : 'hover:text-gold-300 hover:bg-white/5' }}"
                               @if($active) style="background:#1c1a16;box-shadow:inset 3px 0 0 #d8b45a" @endif>
                                <span class="w-8 h-8 rounded-lg flex items-center justify-center text-sm" style="background:{{ $active ? '#2a2418' : '#17161a' }}">{{ $icon }}</span>
                                <span class="whitespace-nowrap">{{ __($label) }}</span>
                                @if($route === 'notifications.index' && $unread)<span class="ml-auto bg-rose-500 text-white text-xs rounded-full px-1.5">{{ $unread }}</span>@endif
                            </a>
                        @endforeach
                    @endif
                @endforeach
            </nav>
            <div class="m-3 rounded-xl p-3 flex items-center gap-3" style="background:#17161a">
                <span class="w-10 h-10 rounded-full flex items-center justify-center font-bold shrink-0" style="background:#d8b45a;color:#0d0d0f">{{ strtoupper(collect(preg_split('/\s+/', trim(auth()->user()->name)))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) }}</span>
                <span class="min-w-0 leading-tight">
                    <span class="block text-sm text-stone-200 truncate">{{ auth()->user()->name }}</span>
                    <span class="inline-block mt-1 text-[10px] uppercase tracking-wider rounded px-1.5 py-0.5" style="background:#2a2418;color:#d8b45a">{{ auth()->user()->role->label() }}</span>
                </span>
                <form method="POST" action="{{ route('logout') }}" class="ml-auto">@csrf
                    <button title="{{ __('Keluar') }}" class="text-stone-500 hover:text-rose-400 text-lg">⎋</button>
                </form>
            </div>
        </aside>

        <div class="flex-1 min-w-0">
            <header class="bg-white border-b border-stone-200 px-4 md:px-6 py-3 flex items-center gap-4">
                <h1 class="font-semibold text-xl">{{ __($__env->yieldContent('title') ?: 'CargoTrace') }}</h1>
                <form method="GET" action="{{ route('shipments.index') }}" class="hidden md:block ml-6">
                    <input name="q" placeholder="{{ __('Cari nomor pengiriman…') }}" class="border border-stone-200 rounded-lg px-3 py-1.5 text-sm w-64 bg-stone-50">
                </form>
                <div class="ml-auto flex items-center gap-4 text-sm">
                    @include('partials.language-switch')
                    <form method="POST" action="{{ route('preferences.currency') }}" title="{{ __('Tampilkan nilai uang dalam mata uang ini (perkiraan kurs)') }}">
                        @csrf
                        <select name="currency" onchange="this.form.submit()" class="border border-stone-200 rounded-lg px-2 py-1 text-sm bg-stone-50 max-w-[10rem]">
                            <option value="">{{ __('Mata uang asli') }}</option>
                            @foreach(App\Support\Money::options() as $code => $text)
                                <option value="{{ $code }}" @selected(App\Support\Money::displayCurrency() === $code)>{{ $code }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </header>
            <main class="px-4 md:px-7 py-6">
@else
            <div class="max-w-7xl mx-auto px-4 pt-4 flex justify-end">@include('partials.language-switch')</div>
            <main class="max-w-7xl mx-auto px-4 py-6">
@endauth
    @if(session('status'))
        <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3">{{ session('status') }}</div>
    @endif
    @if($errors->any() && ! request()->routeIs('login', 'register'))
        <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3">
            <p class="font-semibold">{{ __('Mohon perbaiki hal berikut:') }}</p>
            <ul class="list-disc ml-5 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @yield('content')

    <footer class="py-6 text-xs text-slate-400">
        CargoTrace · {{ __('Proyek UAS Pemrograman Web 2') }} · {{ __('Data peta') }} © <a class="underline" href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> {{ __('kontributor') }}
    </footer>
@auth
            </main>
        </div>
    </div>
@else
            </main>
@endauth
@stack('scripts')
</body>
</html>

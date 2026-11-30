@extends('layouts.app')
@section('title', 'Pengiriman')
@section('content')
<div class="flex flex-wrap items-center justify-between mb-4 gap-2">
    <h1 class="text-2xl font-bold">{{ __('Pengiriman') }}</h1>
    @can('create', App\Models\Shipment::class)
        <a href="{{ route('shipments.create') }}" class="btn-grad text-white rounded-lg px-4 py-2 text-sm">{{ __('+ Pengiriman baru') }}</a>
    @endcan
</div>

<form method="GET" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 text-sm">
    <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Nomor pengiriman…') }}" class="border rounded-lg px-3 py-2 col-span-2">
    <select name="status" class="border rounded-lg px-3 py-2">
        <option value="">{{ __('Semua status') }}</option>
        @foreach(App\Enums\ShipmentStatus::cases() as $st)
            <option value="{{ $st->value }}" @selected(($filters['status'] ?? '') === $st->value)>{{ $st->label() }}</option>
        @endforeach
    </select>
    <select name="carrier_id" class="border rounded-lg px-3 py-2">
        <option value="">{{ __('Semua pengangkut') }}</option>
        @foreach($carriers as $c)<option value="{{ $c->id }}" @selected(($filters['carrier_id'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach
    </select>
    <select name="origin_id" class="border rounded-lg px-3 py-2">
        <option value="">{{ __('Semua asal') }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}" @selected(($filters['origin_id'] ?? '') == $l->id)>{{ $l->name }}</option>@endforeach
    </select>
    <select name="destination_id" class="border rounded-lg px-3 py-2">
        <option value="">{{ __('Semua tujuan') }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}" @selected(($filters['destination_id'] ?? '') == $l->id)>{{ $l->name }}</option>@endforeach
    </select>
    <label class="flex flex-col text-xs text-slate-500">{{ __('Berangkat dari') }}
        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="border rounded-lg px-3 py-2 text-sm text-slate-800"></label>
    <label class="flex flex-col text-xs text-slate-500">{{ __('Berangkat sampai') }}
        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="border rounded-lg px-3 py-2 text-sm text-slate-800"></label>
    <select name="delay" class="border rounded-lg px-3 py-2 self-end">
        <option value="">{{ __('Keterlambatan: semua') }}</option>
        <option value="delayed" @selected(($filters['delay'] ?? '') === 'delayed')>{{ __('Hanya terlambat') }}</option>
        <option value="on_time" @selected(($filters['delay'] ?? '') === 'on_time')>{{ __('Hanya tepat waktu') }}</option>
    </select>
    <select name="sort" class="border rounded-lg px-3 py-2 self-end">
        @foreach(['created_at' => __('Terbaru'), 'shipment_number' => __('Nomor'), 'current_status' => __('Status'), 'expected_departure_at' => __('Keberangkatan'), 'expected_arrival_at' => __('Estimasi tiba')] as $k => $label)
            <option value="{{ $k }}" @selected(($filters['sort'] ?? 'created_at') === $k)>{{ __('Urutkan') }}: {{ __($label) }}</option>
        @endforeach
    </select>
    <select name="direction" class="border rounded-lg px-3 py-2 self-end">
        <option value="desc" @selected(($filters['direction'] ?? 'desc') === 'desc')>{{ __('Menurun') }}</option>
        <option value="asc" @selected(($filters['direction'] ?? '') === 'asc')>{{ __('Menaik') }}</option>
    </select>
    <div class="flex gap-2 self-end col-span-2">
        <button class="btn-grad text-white rounded-lg px-4 py-2">{{ __('Saring') }}</button>
        <a href="{{ route('shipments.index') }}" class="border rounded-lg px-4 py-2 hover:bg-slate-50">{{ __('Atur ulang') }}</a>
    </div>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-100 text-slate-600 text-left">
        <tr><th class="px-3 py-2">{{ __('Nomor') }}</th><th>{{ __('Pelanggan') }}</th><th>{{ __('Pengangkut') }}</th><th>{{ __('Rute') }}</th><th>{{ __('Status') }}</th><th>{{ __('Estimasi tiba') }}</th><th>{{ __('Keterlambatan') }}</th></tr>
        </thead>
        <tbody>
        @forelse($shipments as $s)
            <tr class="border-b last:border-0 hover:bg-slate-50">
                <td class="px-3 py-2"><a class="text-gold-700 font-medium underline" href="{{ route('shipments.show', $s) }}">{{ $s->shipment_number }}</a></td>
                <td>{{ $s->customer->name }}</td>
                <td>{{ $s->carrier->name }}</td>
                <td>{{ $s->origin->name }} → {{ $s->destination->name }}</td>
                <td>@include('partials.status-badge', ['status' => $s->current_status])</td>
                <td>{{ $s->expected_arrival_at->format('d M Y H:i') }}</td>
                <td>@include('partials.delay-badge', ['delay' => $eta->evaluate($s)])</td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-10 text-center text-slate-400">{{ __('Tidak ada pengiriman yang cocok dengan filter.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $shipments->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Log audit')
@section('content')
<h1 class="text-2xl font-bold mb-1">{{ __('Log audit') }}</h1>
<p class="text-sm text-slate-500 mb-4">{{ __('Siapa melakukan apa, kapan, dan pada data mana. Catatan tidak bisa diubah.') }}</p>

<form method="GET" class="bg-white rounded-xl shadow-sm p-4 mb-4 flex flex-wrap gap-3 text-sm">
    <input name="action" value="{{ request('action') }}" placeholder="{{ __('Aksi diawali… (mis. shipment)') }}" class="border rounded-lg px-3 py-2 w-64">
    <select name="entity_type" class="border rounded-lg px-3 py-2">
        <option value="">{{ __('Semua entitas') }}</option>
        @foreach(['Shipment', 'ShipmentException', 'User', 'Carrier', 'Location'] as $e)<option value="{{ $e }}" @selected(request('entity_type') === $e)>{{ $e }}</option>@endforeach
    </select>
    <button class="btn-grad text-white rounded-lg px-4 py-2">{{ __('Saring') }}</button>
    <a href="{{ route('audit.index') }}" class="border rounded-lg px-4 py-2">{{ __('Atur ulang') }}</a>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="bg-slate-100 text-left text-slate-600"><tr><th class="px-3 py-2">{{ __('Waktu') }}</th><th>{{ __('Pelaku') }}</th><th>{{ __('Aksi') }}</th><th>{{ __('Entitas') }}</th><th>{{ __('Lama') }}</th><th>{{ __('Baru') }}</th><th>IP</th></tr></thead>
        <tbody>
        @forelse($logs as $log)
            <tr class="border-b last:border-0 align-top">
                <td class="px-3 py-2 whitespace-nowrap">{{ $log->created_at->format('d M Y H:i:s') }}</td>
                <td>{{ $log->actor?->name ?? __('sistem') }}</td>
                <td class="font-mono">{{ $log->action }}</td>
                <td>{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                <td class="font-mono text-slate-500 max-w-xs break-words">{{ $log->old_values ? json_encode($log->old_values) : '–' }}</td>
                <td class="font-mono text-slate-700 max-w-xs break-words">{{ $log->new_values ? json_encode($log->new_values) : '–' }}</td>
                <td>{{ $log->ip_address }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-8 text-center text-slate-400">{{ __('Belum ada catatan audit.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection

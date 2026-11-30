@extends('layouts.app')
@section('title', 'Notifikasi')
@section('content')
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">{{ __('Notifikasi') }}</h1>
    @if(auth()->user()->unreadNotifications()->count())
        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf
            <button class="border rounded-lg px-4 py-2 text-sm hover:bg-slate-100">{{ __('Tandai semua dibaca') }}</button></form>
    @endif
</div>
<div class="bg-white rounded-xl shadow-sm divide-y">
    @forelse($notifications as $n)
        <a href="{{ route('notifications.read', $n->id) }}" class="block px-4 py-3 hover:bg-slate-50 {{ $n->read_at ? '' : 'bg-amber-50' }}">
            <p class="text-sm font-medium">{{ __($n->data['title'] ?? 'Notifikasi') }}
                @unless($n->read_at)<span class="ml-1 text-xs bg-gold-500 text-white rounded-full px-2">{{ __('baru') }}</span>@endunless</p>
            <p class="text-sm text-slate-600">{{ $n->data['message'] ?? '' }}</p>
            <p class="text-xs text-slate-400">{{ $n->created_at->diffForHumans() }} · {{ $n->data['shipment_number'] ?? '' }}</p>
        </a>
    @empty
        <p class="px-4 py-10 text-center text-slate-400">{{ __('Tidak ada notifikasi.') }}</p>
    @endforelse
</div>
<div class="mt-4">{{ $notifications->links() }}</div>
@endsection

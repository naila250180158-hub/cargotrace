@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">{{ __('Pengguna') }}</h1>
    <a href="{{ route('users.create') }}" class="btn-grad text-white rounded-lg px-4 py-2 text-sm">{{ __('+ Pengguna baru') }}</a>
</div>
<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-100 text-left text-slate-600"><tr><th class="px-3 py-2">{{ __('Nama') }}</th><th>{{ __('Email') }}</th><th>{{ __('Peran') }}</th><th>{{ __('Perusahaan') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($users as $u)
            <tr class="border-b last:border-0">
                <td class="px-3 py-2 font-medium">{{ $u->name }}</td>
                <td>{{ $u->email }}</td>
                <td><span class="px-2 py-0.5 rounded-full text-xs bg-slate-100">{{ $u->role->label() }}</span></td>
                <td>{{ $u->company }}</td>
                <td class="text-right pr-3 whitespace-nowrap">
                    <a class="text-gold-700 underline mr-3" href="{{ route('users.edit', $u) }}">{{ __('Ubah') }}</a>
                    @unless($u->is(auth()->user()))
                        <form method="POST" action="{{ route('users.destroy', $u) }}" class="inline" onsubmit="return confirm('{{ __('Hapus pengguna ini?') }}')">
                            @csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('Hapus') }}</button></form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $users->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Pengangkut')
@section('content')
<h1 class="text-2xl font-bold mb-4">{{ __('Pengangkut') }}</h1>

<form method="POST" action="{{ route('carriers.store') }}" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid md:grid-cols-5 gap-3 items-start">
    @csrf
    @include('partials.carrier-fields')
    <button class="md:col-span-5 btn-grad text-white rounded-lg px-4 py-2 w-fit">{{ __('Tambah pengangkut') }}</button>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-100 text-left text-slate-600"><tr><th class="px-3 py-2">{{ __('Nama') }}</th><th>{{ __('Kode') }}</th><th>{{ __('Kontak') }}</th><th>{{ __('Aktif') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($items as $c)
            <tr class="border-b last:border-0">
                <td class="px-3 py-2 font-medium">{{ $c->name }}</td>
                <td>{{ $c->code }}</td>
                <td>{{ $c->contact_email }} {{ $c->phone }}</td>
                <td>{{ $c->is_active ? __('Ya') : __('Tidak') }}</td>
                <td class="text-right pr-3 whitespace-nowrap">
                    <a class="text-gold-700 underline mr-3" href="{{ route('carriers.edit', $c) }}">{{ __('Ubah') }}</a>
                    <form method="POST" action="{{ route('carriers.destroy', $c) }}" class="inline" onsubmit="return confirm('{{ __('Hapus pengangkut ini?') }}')">
                        @csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('Hapus') }}</button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $items->links() }}</div>
@endsection

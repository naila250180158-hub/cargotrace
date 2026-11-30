@extends('layouts.app')
@section('title', 'Lokasi')
@section('content')
<h1 class="text-2xl font-bold mb-4">{{ __('Lokasi') }}</h1>

<form method="POST" action="{{ route('locations.store') }}" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid md:grid-cols-3 gap-3 items-start">
    @csrf
    @include('partials.location-fields')
    <button class="md:col-span-3 btn-grad text-white rounded-lg px-4 py-2 w-fit">{{ __('Tambah lokasi') }}</button>
</form>

<div class="bg-white rounded-xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-100 text-left text-slate-600"><tr><th class="px-3 py-2">{{ __('Nama') }}</th><th>{{ __('Kode') }}</th><th>{{ __('Jenis') }}</th><th>{{ __('Negara') }}</th><th>{{ __('Koordinat') }}</th><th></th></tr></thead>
        <tbody>
        @foreach($items as $l)
            <tr class="border-b last:border-0">
                <td class="px-3 py-2 font-medium">{{ $l->name }}</td>
                <td>{{ $l->code }}</td><td>{{ ['port' => __('Pelabuhan'), 'airport' => __('Bandara'), 'warehouse' => __('Gudang'), 'city' => __('Kota')][$l->type] ?? ucfirst($l->type) }}</td><td>{{ $l->country }}</td>
                <td class="text-xs">{{ $l->latitude }}, {{ $l->longitude }}</td>
                <td class="text-right pr-3 whitespace-nowrap">
                    <a class="text-gold-700 underline mr-3" href="{{ route('locations.edit', $l) }}">{{ __('Ubah') }}</a>
                    <form method="POST" action="{{ route('locations.destroy', $l) }}" class="inline" onsubmit="return confirm('{{ __('Hapus lokasi ini?') }}')">
                        @csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('Hapus') }}</button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $items->links() }}</div>
@endsection

@push('scripts')
@php
    $jsT = ['searching' => __('Mencari…'), 'min3' => __('Ketik minimal 3 karakter.'), 'click' => __('Klik hasil untuk mengisi koordinat:'), 'filled' => __('Koordinat terisi.'), 'fail' => __('Pencarian gagal. Isi koordinat secara manual.')];
@endphp
<script>
(function () {
    const T = @json($jsT);
    document.querySelectorAll('.geo-box').forEach(box => {
        const form = box.closest('form');
        const q = box.querySelector('.geo-q'), msg = box.querySelector('.geo-msg'), list = box.querySelector('.geo-results');
        async function search() {
            msg.textContent = T.searching; list.replaceChildren();
            try {
                const res = await fetch("{{ route('geocode') }}?q=" + encodeURIComponent(q.value), { headers: { 'Accept': 'application/json' } });
                if (res.status === 422) { msg.textContent = T.min3; return; }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                msg.textContent = data.available ? T.click : data.message;
                data.results.forEach(r => {
                    const li = document.createElement('li');
                    const b = document.createElement('button');
                    b.type = 'button'; b.className = 'text-left underline text-gold-700';
                    b.textContent = `${r.label}  (${r.latitude}, ${r.longitude})`;
                    b.onclick = () => {
                        form.querySelector('.geo-lat').value = r.latitude;
                        form.querySelector('.geo-lng').value = r.longitude;
                        msg.textContent = T.filled; list.replaceChildren();
                    };
                    li.appendChild(b); list.appendChild(li);
                });
            } catch (e) { msg.textContent = T.fail; }
        }
        box.querySelector('.geo-btn').onclick = search;
        q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    });
})();
</script>
@endpush

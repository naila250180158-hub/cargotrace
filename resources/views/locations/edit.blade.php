@extends('layouts.app')
@section('title', 'Ubah lokasi')
@section('content')
<h1 class="text-2xl font-bold mb-4">{{ __('Ubah lokasi') }}</h1>
<form method="POST" action="{{ route('locations.update', $item) }}" class="bg-white rounded-xl shadow-sm p-6 grid md:grid-cols-3 gap-4">
    @csrf @method('PUT')
    @include('partials.location-fields')
    <div class="md:col-span-3 flex gap-2">
        <button class="btn-grad text-white rounded-lg px-5 py-2">{{ __('Simpan') }}</button>
        <a href="{{ route('locations.index') }}" class="border rounded-lg px-5 py-2 hover:bg-slate-50">{{ __('Batal') }}</a>
    </div>
</form>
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

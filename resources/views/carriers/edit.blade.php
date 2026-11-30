@extends('layouts.app')
@section('title', 'Ubah pengangkut')
@section('content')
<h1 class="text-2xl font-bold mb-4">{{ __('Ubah pengangkut') }}</h1>
<form method="POST" action="{{ route('carriers.update', $item) }}" class="bg-white rounded-xl shadow-sm p-6 grid md:grid-cols-2 gap-4 max-w-3xl">
    @csrf @method('PUT')
    @include('partials.carrier-fields')
    <div class="md:col-span-2 flex gap-2">
        <button class="btn-grad text-white rounded-lg px-5 py-2">{{ __('Simpan') }}</button>
        <a href="{{ route('carriers.index') }}" class="border rounded-lg px-5 py-2 hover:bg-slate-50">{{ __('Batal') }}</a>
    </div>
</form>
@endsection

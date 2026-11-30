@extends('layouts.app')
@php $editing = $user->exists; @endphp
@section('title', $editing ? 'Ubah pengguna' : 'Pengguna baru')
@section('content')
<h1 class="text-2xl font-bold mb-4">{{ $editing ? __('Ubah pengguna') : __('Pengguna baru') }}</h1>
<form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="bg-white rounded-xl shadow-sm p-6 grid md:grid-cols-2 gap-4 max-w-3xl text-sm">
    @csrf
    @if($editing) @method('PUT') @endif
    <label>{{ __('Nama') }} <input name="name" required value="{{ old('name', $user->name) }}" class="w-full border rounded-lg px-3 py-2"></label>
    <label>Email <input name="email" type="email" required value="{{ old('email', $user->email) }}" class="w-full border rounded-lg px-3 py-2"></label>
    <label>{{ __('Peran') }}
        <select name="role" class="w-full border rounded-lg px-3 py-2">
            @foreach(App\Enums\UserRole::cases() as $r)
                <option value="{{ $r->value }}" @selected(old('role', $user->role?->value ?? 'customer') === $r->value)>{{ $r->label() }}</option>
            @endforeach
        </select></label>
    <label>{{ __('Kata sandi') }} {{ $editing ? __('(kosongkan jika tidak diubah)') : __('(min. 8 karakter)') }}
        <input name="password" type="password" {{ $editing ? '' : 'required' }} class="w-full border rounded-lg px-3 py-2"></label>
    <label>{{ __('Perusahaan') }} <input name="company" value="{{ old('company', $user->company) }}" class="w-full border rounded-lg px-3 py-2"></label>
    <label>{{ __('Telepon') }} <input name="phone" value="{{ old('phone', $user->phone) }}" class="w-full border rounded-lg px-3 py-2"></label>
    <div class="md:col-span-2 flex gap-2">
        <button class="btn-grad text-white rounded-lg px-5 py-2">{{ __('Simpan') }}</button>
        <a href="{{ route('users.index') }}" class="border rounded-lg px-5 py-2 hover:bg-slate-50">{{ __('Batal') }}</a>
    </div>
</form>
@endsection

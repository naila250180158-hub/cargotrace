@extends('layouts.app')
@section('title', 'Daftar')
@section('content')
<div class="max-w-md mx-auto mt-10 bg-white rounded-xl shadow p-8">
    <h1 class="text-xl font-bold mb-4">{{ __('Buat akun pelanggan') }}</h1>
    <form method="POST" action="{{ url('/register') }}" class="space-y-4">
        @csrf
        @foreach([['name',__('Nama lengkap'),'text'],['email','Email','email'],['company',__('Perusahaan (opsional)'),'text'],['phone',__('Telepon (opsional)'),'text']] as [$f,$label,$type])
            <div>
                <label class="block text-sm font-medium mb-1" for="{{ $f }}">{{ $label }}</label>
                <input id="{{ $f }}" name="{{ $f }}" type="{{ $type }}" value="{{ old($f) }}" {{ in_array($f,['name','email']) ? 'required' : '' }}
                       class="w-full rounded-lg border border-slate-300 px-3 py-2">
                @error($f)<p class="text-rose-600 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div>
            <label class="block text-sm font-medium mb-1" for="password">{{ __('Kata sandi') }} {{ __('(min. 8 karakter)') }}</label>
            <input id="password" name="password" type="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
            @error('password')<p class="text-rose-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium mb-1" for="password_confirmation">{{ __('Konfirmasi kata sandi') }}</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
        </div>
        <button class="w-full btn-grad text-white rounded-lg py-2">{{ __('Daftar') }}</button>
    </form>
    <p class="text-sm text-slate-500 mt-4">{{ __('Sudah punya akun?') }} <a class="text-gold-600 underline" href="{{ route('login') }}">{{ __('Masuk') }}</a></p>
</div>
@endsection

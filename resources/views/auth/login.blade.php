@extends('layouts.app')
@section('title', 'Masuk')
@section('content')
<div class="max-w-md mx-auto mt-10 bg-white rounded-xl shadow p-8">
    <h1 class="text-2xl font-bold mb-1">Cargo<span class="text-gold-500">Trace</span></h1>
    <p class="text-slate-500 mb-6">{{ __('Pelacakan dan visibilitas pengiriman global') }}</p>

    <form method="POST" action="{{ url('/login') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-sm font-medium mb-1" for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   class="w-full rounded-lg border-slate-300 border px-3 py-2 @error('email') border-rose-500 @enderror">
            @error('email')<p class="text-rose-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium mb-1" for="password">{{ __('Kata sandi') }}</label>
            <input id="password" name="password" type="password" required class="w-full rounded-lg border-slate-300 border px-3 py-2">
            @error('password')<p class="text-rose-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> {{ __('Ingat saya') }}</label>
        <button class="w-full btn-grad text-white rounded-lg py-2">{{ __('Masuk') }}</button>
    </form>
    <p class="text-sm text-slate-500 mt-4">{{ __('Pelanggan baru?') }} <a class="text-gold-600 underline" href="{{ route('register') }}">{{ __('Buat akun') }}</a></p>
    <p class="mt-2 text-sm text-slate-500">{{ __('Hanya ingin melacak kiriman?') }} <a href="{{ route('track') }}" class="text-gold-600 underline">{{ __('Lacak tanpa login') }}</a></p>
</div>
@endsection

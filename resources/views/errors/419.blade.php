<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>419 · CargoTrace</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
{{-- Standalone page (no layout): error pages may render without a session. --}}
<div class="max-w-lg mx-auto mt-24 text-center px-4">
    <p class="text-6xl font-bold text-gold-500">419</p>
    <h1 class="text-2xl font-semibold mt-2">{{ __('Halaman kedaluwarsa') }}</h1>
    <p class="text-slate-500 mt-2">{{ __('Sesi Anda berakhir. Kembali, muat ulang halaman, lalu coba lagi.') }}</p>
    <a href="{{ url('/dashboard') }}" class="inline-block mt-6 bg-gold-600 text-white rounded-lg px-4 py-2">{{ __('Kembali ke dasbor') }}</a>
</div>
</body>
</html>

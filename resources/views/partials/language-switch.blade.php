<div class="inline-flex rounded-lg border border-stone-200 overflow-hidden text-xs" title="{{ __('Bahasa tampilan') }}">
    @foreach(['id' => 'ID', 'en' => 'EN'] as $code => $text)
        <form method="POST" action="{{ route('language.switch', $code) }}">
            @csrf
            <button type="submit" class="px-2.5 py-1.5 {{ app()->getLocale() === $code ? 'bg-gold-600 text-white font-semibold' : 'bg-white text-stone-600 hover:bg-stone-50' }}">{{ $text }}</button>
        </form>
    @endforeach
</div>

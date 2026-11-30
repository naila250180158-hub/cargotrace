@if($delay['is_delayed'])
    <span title="{{ $delay['reason'] }}" class="inline-block px-2 py-0.5 rounded-full text-xs font-medium {{ $delay['severity']->color() }}">
        {{ __('Terlambat :h jam', ['h' => $delay['delay_hours']]) }} · {{ $delay['severity']->label() }}
    </span>
@elseif($delay['basis'] === 'cancelled')
    <span class="text-xs text-slate-400">–</span>
@else
    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700">{{ __('Tepat waktu') }}</span>
@endif

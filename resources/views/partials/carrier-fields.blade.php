@php $c = $item ?? null; @endphp
<label class="text-sm">{{ __('Nama') }}
    <input name="name" required value="{{ old('name', $c?->name) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Kode') }}
    <input name="code" required value="{{ old('code', $c?->code) }}" placeholder="{{ __('mis. SMD') }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('E-mail kontak') }}
    <input name="contact_email" type="email" value="{{ old('contact_email', $c?->contact_email) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm">{{ __('Telepon') }}
    <input name="phone" value="{{ old('phone', $c?->phone) }}" class="w-full border rounded-lg px-3 py-2"></label>
<label class="text-sm flex items-center gap-2 mt-6">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $c?->is_active ?? true))> {{ __('Aktif') }}</label>

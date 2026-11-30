@extends('layouts.app')
@php $editing = $shipment->exists; @endphp
@section('title', $editing ? __('Ubah').' '.$shipment->shipment_number : 'Pengiriman baru')
@section('content')
@php
    $fmt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : '';
    $existingItems = $shipment->items->map(fn ($i) => [
        'description' => $i->description, 'quantity' => $i->quantity, 'weight_kg' => $i->weight_kg, 'hs_code' => $i->hs_code,
    ])->all();
    $initialItems = old('items', $existingItems ?: [['description' => '', 'quantity' => 1]]);
@endphp
<h1 class="text-2xl font-bold mb-4">{{ $editing ? __('Ubah').' '.$shipment->shipment_number : __('Pengiriman baru') }}</h1>

<form method="POST" action="{{ $editing ? route('shipments.update', $shipment) : route('shipments.store') }}" class="bg-white rounded-xl shadow-sm p-6 space-y-5">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="grid md:grid-cols-3 gap-4 text-sm">
        <label>Pelanggan
            <select name="customer_id" required class="w-full border rounded-lg px-3 py-2">
                <option value="">{{ __('– pilih –') }}</option>
                @foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id', $shipment->customer_id) == $c->id)>{{ $c->name }}{{ $c->company ? ' – '.$c->company : '' }}</option>@endforeach
            </select></label>
        <label>Pengangkut
            <select name="carrier_id" required class="w-full border rounded-lg px-3 py-2">
                <option value="">{{ __('– pilih –') }}</option>
                @foreach($carriers as $c)<option value="{{ $c->id }}" @selected(old('carrier_id', $shipment->carrier_id) == $c->id)>{{ $c->name }}</option>@endforeach
            </select></label>
        <label>{{ __('Operator penanggung jawab') }}
            <select name="assigned_operator_id" class="w-full border rounded-lg px-3 py-2">
                <option value="">{{ __('– saya / tidak ada –') }}</option>
                @foreach($operators as $o)<option value="{{ $o->id }}" @selected(old('assigned_operator_id', $shipment->assigned_operator_id) == $o->id)>{{ $o->name }} ({{ $o->role->label() }})</option>@endforeach
            </select></label>

        <label>Asal
            <select name="origin_id" required class="w-full border rounded-lg px-3 py-2">
                <option value="">{{ __('– pilih –') }}</option>
                @foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('origin_id', $shipment->origin_id) == $l->id)>{{ $l->name }} ({{ $l->code }})</option>@endforeach
            </select></label>
        <label>Tujuan
            <select name="destination_id" required class="w-full border rounded-lg px-3 py-2">
                <option value="">{{ __('– pilih –') }}</option>
                @foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('destination_id', $shipment->destination_id) == $l->id)>{{ $l->name }} ({{ $l->code }})</option>@endforeach
            </select></label>
        <label>Jenis kargo
            <input name="cargo_type" required value="{{ old('cargo_type', $shipment->cargo_type) }}" placeholder="{{ __('mis. Elektronik, Minyak sawit, Tekstil') }}" class="w-full border rounded-lg px-3 py-2"></label>

        <label>{{ __('Berat (kg)') }}
            <input name="weight_kg" type="number" step="0.01" min="0.01" required value="{{ old('weight_kg', $shipment->weight_kg) }}" class="w-full border rounded-lg px-3 py-2"></label>
        <label>{{ __('Volume (m³)') }}
            <input name="volume_cbm" type="number" step="0.01" min="0.01" required value="{{ old('volume_cbm', $shipment->volume_cbm) }}" class="w-full border rounded-lg px-3 py-2"></label>
        @foreach(['cargo_value' => __('Nilai kargo'), 'shipping_cost' => __('Biaya pengiriman')] as $field => $label)
            <div class="md:col-span-2">
                <span class="block">{{ $label }} <span class="text-xs text-slate-400">{{ __('(opsional)') }}</span></span>
                <div class="flex gap-2">
                    <input name="{{ $field }}" type="number" step="0.01" min="0" value="{{ old($field, $shipment->$field) }}" placeholder="0.00" class="w-full border rounded-lg px-3 py-2">
                    <select name="{{ $field }}_currency" class="border rounded-lg px-2 py-2 w-56">
                        <option value="">{{ __('Mata uang') }}</option>
                        @foreach(App\Support\Money::options() as $code => $text)
                            <option value="{{ $code }}" @selected(old($field.'_currency', $shipment->{$field.'_currency'}) === $code)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endforeach

        <label>{{ __('Estimasi berangkat') }}
            <input name="expected_departure_at" type="datetime-local" required value="{{ old('expected_departure_at', $fmt($shipment->expected_departure_at)) }}" class="w-full border rounded-lg px-3 py-2"></label>
        <label>{{ __('Estimasi tiba (janji ke pelanggan)') }}
            <input name="expected_arrival_at" type="datetime-local" required value="{{ old('expected_arrival_at', $fmt($shipment->expected_arrival_at)) }}" class="w-full border rounded-lg px-3 py-2"></label>
        <label>{{ __('Perkiraan tiba (ETA)') }}
            <input name="estimated_arrival_at" type="datetime-local" value="{{ old('estimated_arrival_at', $fmt($shipment->estimated_arrival_at)) }}" class="w-full border rounded-lg px-3 py-2">
            <span class="text-xs text-slate-400">{{ __('Kosong = sama dengan estimasi tiba') }}</span></label>
    </div>

    <label class="block text-sm">{{ __('Catatan') }}
        <textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2">{{ old('notes', $shipment->notes) }}</textarea></label>

    <div>
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-semibold">Barang kargo</h2>
            <button type="button" id="addItem" class="text-sm border rounded-lg px-3 py-1 hover:bg-slate-50">{{ __('+ Tambah barang') }}</button>
        </div>
        <div id="items" class="space-y-2"></div>
        @error('items')<p class="text-rose-600 text-sm">{{ $message }}</p>@enderror
    </div>

    <div class="flex gap-2">
        <button class="btn-grad text-white rounded-lg px-5 py-2">{{ $editing ? __('Simpan perubahan') : __('Buat pengiriman') }}</button>
        <a href="{{ $editing ? route('shipments.show', $shipment) : route('shipments.index') }}" class="border rounded-lg px-5 py-2 hover:bg-slate-50">{{ __('Batal') }}</a>
    </div>
    @unless($editing)<p class="text-xs text-slate-400">{{ __('Status awal adalah CREATED. Status hanya bisa berubah lewat peristiwa pelacakan.') }}</p>@endunless
</form>
@endsection

@push('scripts')
@php
    $jsT = ['desc' => __('Deskripsi'), 'qty' => __('Jumlah'), 'kg' => __('kg (opsional)'), 'hs' => __('Kode HS (opsional)')];
@endphp
<script>
(function () {
    const T = @json($jsT);
    const initial = @json($initialItems);
    const wrap = document.getElementById('items');
    let idx = 0;

    function field(name, type, ph, val, cls) {
        const i = document.createElement('input');
        i.name = name; i.type = type; i.placeholder = ph; i.value = val ?? '';
        i.className = 'border rounded-lg px-3 py-2 text-sm ' + cls;
        if (type === 'number') { i.step = 'any'; i.min = '0'; }
        return i;
    }
    function addRow(v) {
        const n = idx++;
        const row = document.createElement('div');
        row.className = 'flex flex-wrap gap-2';
        const desc = field(`items[${n}][description]`, 'text', T.desc, v.description, 'flex-1 min-w-[10rem]'); desc.required = true;
        const qty = field(`items[${n}][quantity]`, 'number', T.qty, v.quantity, 'w-24'); qty.required = true; qty.min = '1';
        const wt = field(`items[${n}][weight_kg]`, 'number', T.kg, v.weight_kg, 'w-28');
        const hs = field(`items[${n}][hs_code]`, 'text', T.hs, v.hs_code, 'w-32');
        const del = document.createElement('button');
        del.type = 'button'; del.textContent = '✕'; del.className = 'px-3 text-rose-600';
        del.onclick = () => { if (wrap.children.length > 1) row.remove(); };
        row.append(desc, qty, wt, hs, del);
        wrap.appendChild(row);
    }
    (initial.length ? initial : [{ description: '', quantity: 1 }]).forEach(addRow);
    document.getElementById('addItem').onclick = () => addRow({ description: '', quantity: 1 });
})();
</script>
@endpush

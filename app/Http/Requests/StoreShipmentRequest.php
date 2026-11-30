<?php

namespace App\Http\Requests;

use App\Models\Shipment;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Shipment::class) ?? false;
    }

    /** `current_status` and `shipment_number` are NOT accepted from the client. */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('users', 'id')->where('role', 'customer')],
            'carrier_id' => ['required', Rule::exists('carriers', 'id')->where('is_active', true)],
            'origin_id' => ['required', 'exists:locations,id'],
            'destination_id' => ['required', 'exists:locations,id', 'different:origin_id'],
            'assigned_operator_id' => ['nullable', Rule::exists('users', 'id')->whereIn('role', ['admin', 'operator'])],
            'cargo_type' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'weight_kg' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'volume_cbm' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'cargo_value' => ['nullable', 'numeric', 'gte:0', 'max:9999999999999', 'required_with:cargo_value_currency'],
            'cargo_value_currency' => ['nullable', Rule::in(Money::codes()), 'required_with:cargo_value'],
            'shipping_cost' => ['nullable', 'numeric', 'gte:0', 'max:9999999999999', 'required_with:shipping_cost_currency'],
            'shipping_cost_currency' => ['nullable', Rule::in(Money::codes()), 'required_with:shipping_cost'],
            'expected_departure_at' => ['required', 'date'],
            'expected_arrival_at' => ['required', 'date', 'after:expected_departure_at'],
            'estimated_arrival_at' => ['nullable', 'date', 'after:expected_departure_at'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.weight_kg' => ['nullable', 'numeric', 'gt:0'],
            'items.*.hs_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'destination_id.different' => __('Asal dan tujuan harus lokasi yang berbeda.'),
            'expected_arrival_at.after' => __('Estimasi tiba harus setelah estimasi berangkat.'),
            'items.required' => __('Tambahkan minimal satu barang kargo.'),
        ];
    }
}

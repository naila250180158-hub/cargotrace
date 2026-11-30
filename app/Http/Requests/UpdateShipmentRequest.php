<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('shipment')) ?? false;
    }

    /** PATCH allows partial updates, so every field is `sometimes`. Status is never accepted. */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'required', Rule::exists('users', 'id')->where('role', 'customer')],
            'carrier_id' => ['sometimes', 'required', Rule::exists('carriers', 'id')->where('is_active', true)],
            'origin_id' => ['sometimes', 'required', 'exists:locations,id'],
            'destination_id' => ['sometimes', 'required', 'exists:locations,id'],
            'assigned_operator_id' => ['sometimes', 'nullable', Rule::exists('users', 'id')->whereIn('role', ['admin', 'operator'])],
            'cargo_type' => ['sometimes', 'required', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'weight_kg' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:9999999'],
            'volume_cbm' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999'],
            'cargo_value' => ['sometimes', 'nullable', 'numeric', 'gte:0', 'max:9999999999999', 'required_with:cargo_value_currency'],
            'cargo_value_currency' => ['sometimes', 'nullable', Rule::in(Money::codes()), 'required_with:cargo_value'],
            'shipping_cost' => ['sometimes', 'nullable', 'numeric', 'gte:0', 'max:9999999999999', 'required_with:shipping_cost_currency'],
            'shipping_cost_currency' => ['sometimes', 'nullable', Rule::in(Money::codes()), 'required_with:shipping_cost'],
            'expected_departure_at' => ['sometimes', 'required', 'date'],
            'expected_arrival_at' => ['sometimes', 'required', 'date'],
            'estimated_arrival_at' => ['sometimes', 'required', 'date'],
            'items' => ['sometimes', 'required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:1000000'],
            'items.*.weight_kg' => ['nullable', 'numeric', 'gt:0'],
            'items.*.hs_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** Cross-field rules must also consider the values already stored. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $shipment = $this->route('shipment');

            $origin = $this->input('origin_id', $shipment->origin_id);
            $destination = $this->input('destination_id', $shipment->destination_id);
            if ((int) $origin === (int) $destination) {
                $validator->errors()->add('destination_id', 'Origin and destination must be different locations.');
            }

            $departure = strtotime((string) $this->input('expected_departure_at', $shipment->expected_departure_at));
            $arrival = strtotime((string) $this->input('expected_arrival_at', $shipment->expected_arrival_at));
            if ($departure !== false && $arrival !== false && $arrival <= $departure) {
                $validator->errors()->add('expected_arrival_at', 'Expected arrival must be after the expected departure.');
            }
        }];
    }
}

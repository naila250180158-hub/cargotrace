<?php

namespace App\Http\Requests;

use App\Enums\EventType;
use App\Enums\ShipmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTrackingEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('addTracking', $this->route('shipment')) ?? false;
    }

    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(EventType::manualValues())],
            'status' => ['required_if:event_type,'.EventType::StatusChange->value, 'nullable', Rule::in(ShipmentStatus::values())],
            'occurred_at' => ['required', 'date'],
            'location_id' => ['nullable', 'exists:locations,id'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'description' => ['nullable', 'string', 'max:1000'],
            'estimated_arrival_at' => ['nullable', 'date'],
        ];
    }
}

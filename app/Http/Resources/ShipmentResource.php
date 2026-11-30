<?php

namespace App\Http\Resources;

use App\Services\EtaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $delay = app(EtaService::class)->evaluate($this->resource);

        return [
            'id' => $this->id,
            'shipment_number' => $this->shipment_number,
            'status' => $this->current_status->value,
            'cargo_type' => $this->cargo_type,
            'weight_kg' => $this->weight_kg,
            'volume_cbm' => $this->volume_cbm,
            'cargo_value' => ['amount' => $this->cargo_value, 'currency' => $this->cargo_value_currency],
            'shipping_cost' => ['amount' => $this->shipping_cost, 'currency' => $this->shipping_cost_currency],
            'notes' => $this->notes,
            'expected_departure_at' => $this->expected_departure_at->toIso8601String(),
            'expected_arrival_at' => $this->expected_arrival_at->toIso8601String(),
            'estimated_arrival_at' => $this->estimated_arrival_at->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'delay' => [
                'is_delayed' => $delay['is_delayed'],
                'delay_hours' => $delay['delay_hours'],
                'severity' => $delay['severity']?->value,
                'reason' => $delay['reason'],
                'values' => $delay['values'],
            ],
            'customer' => $this->whenLoaded('customer', fn () => ['id' => $this->customer->id, 'name' => $this->customer->name]),
            'carrier' => new CarrierResource($this->whenLoaded('carrier')),
            'origin' => new LocationResource($this->whenLoaded('origin')),
            'destination' => new LocationResource($this->whenLoaded('destination')),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'description' => $i->description, 'quantity' => $i->quantity,
                'weight_kg' => $i->weight_kg, 'hs_code' => $i->hs_code,
            ])),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}

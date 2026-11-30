<?php

namespace Tests;

use App\Enums\ShipmentStatus;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function admin(array $o = []): User
    {
        return User::factory()->admin()->create($o);
    }

    protected function operator(array $o = []): User
    {
        return User::factory()->operator()->create($o);
    }

    protected function customer(array $o = []): User
    {
        return User::factory()->customer()->create($o);
    }

    /** A shipment owned by $customer, created by $operator (assigned to the same operator). */
    protected function shipment(?User $customer = null, ?User $operator = null, array $o = []): Shipment
    {
        $operator ??= $this->operator();

        return Shipment::factory()->create($o + [
            'customer_id' => ($customer ?? $this->customer())->id,
            'created_by' => $operator->id,
            'assigned_operator_id' => $operator->id,
        ]);
    }

    /** Valid request body for creating a shipment (override single fields per test). */
    protected function shipmentPayload(array $o = []): array
    {
        return $o + [
            'customer_id' => $this->customer()->id,
            'carrier_id' => Carrier::factory()->create()->id,
            'origin_id' => Location::factory()->create()->id,
            'destination_id' => Location::factory()->create()->id,
            'cargo_type' => 'Electronics',
            'weight_kg' => 1200.5,
            'volume_cbm' => 18.2,
            'expected_departure_at' => now()->addDay()->format('Y-m-d H:i'),
            'expected_arrival_at' => now()->addDays(20)->format('Y-m-d H:i'),
            'items' => [['description' => 'LED panels', 'quantity' => 10]],
        ];
    }
}


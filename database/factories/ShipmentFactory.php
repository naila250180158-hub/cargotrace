<?php

namespace Database\Factories;

use App\Enums\ShipmentStatus;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Shipment> */
class ShipmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shipment_number' => 'CT-'.now()->format('Ymd').'-'.strtoupper(fake()->unique()->bothify('????')),
            'customer_id' => User::factory()->customer(),
            'carrier_id' => Carrier::factory(),
            'origin_id' => Location::factory(),
            'destination_id' => Location::factory(),
            'created_by' => User::factory()->operator(),
            'cargo_type' => fake()->randomElement(['Electronics', 'Palm oil', 'Textiles', 'Furniture', 'Coffee beans']),
            'weight_kg' => fake()->randomFloat(2, 500, 20000),
            'volume_cbm' => fake()->randomFloat(2, 5, 60),
            'expected_departure_at' => now()->addDay(),
            'expected_arrival_at' => now()->addDays(20),
            'estimated_arrival_at' => fn (array $a) => $a['expected_arrival_at'],
            'current_status' => ShipmentStatus::Created,
        ];
    }

    public function status(ShipmentStatus $status): static
    {
        return $this->state(['current_status' => $status]);
    }

    /** A shipment whose ETA is $hours later than the promise. */
    public function lateByHours(float $hours): static
    {
        return $this->state(fn (array $a) => [
            'estimated_arrival_at' => \Illuminate\Support\Carbon::parse($a['expected_arrival_at'])->addMinutes((int) round($hours * 60)),
        ]);
    }
}

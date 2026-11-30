<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'code', 'type', 'city', 'country', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    /** True when any shipment (as origin/destination) or tracking event refers to it. */
    public function used(): bool
    {
        return Shipment::withTrashed()->where('origin_id', $this->id)->orWhere('destination_id', $this->id)->exists()
            || TrackingEvent::where('location_id', $this->id)->exists();
    }
}

<?php

namespace App\Models;

use App\Enums\EventType;
use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackingEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'shipment_id', 'event_type', 'status', 'location_id', 'location_name',
        'latitude', 'longitude', 'description', 'is_exception', 'occurred_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => EventType::class,
            'status' => ShipmentStatus::class,
            'is_exception' => 'boolean',
            'occurred_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

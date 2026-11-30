<?php

namespace App\Models;

use App\Enums\ExceptionStatus;
use App\Enums\ShipmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use HasFactory, SoftDeletes;

    /** Columns the list may be sorted by (whitelist - never trust the query string). */
    public const SORTABLE = [
        'shipment_number', 'current_status', 'expected_departure_at', 'expected_arrival_at', 'created_at',
    ];

    protected $fillable = [
        'shipment_number', 'customer_id', 'carrier_id', 'origin_id', 'destination_id',
        'created_by', 'assigned_operator_id', 'cargo_type', 'notes', 'weight_kg', 'volume_cbm',
        'cargo_value', 'cargo_value_currency', 'shipping_cost', 'shipping_cost_currency',
        'expected_departure_at', 'expected_arrival_at', 'estimated_arrival_at',
        'actual_departure_at', 'delivered_at', 'current_status',
    ];

    protected function casts(): array
    {
        return [
            'current_status' => ShipmentStatus::class,
            'expected_departure_at' => 'datetime',
            'expected_arrival_at' => 'datetime',
            'estimated_arrival_at' => 'datetime',
            'actual_departure_at' => 'datetime',
            'delivered_at' => 'datetime',
            'weight_kg' => 'float',
            'volume_cbm' => 'float',
            'cargo_value' => 'float',
            'shipping_cost' => 'float',
        ];
    }

    // ---- relations -------------------------------------------------------

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignedOperator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_operator_id');
    }

    // A shipment has many items / events / exceptions -> hasMany.
    public function items(): HasMany
    {
        return $this->hasMany(ShipmentItem::class);
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(TrackingEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(ShipmentException::class);
    }

    // ---- helpers ---------------------------------------------------------

    /**
     * The newest event that carries coordinates = "current location".
     * Events without coordinates are ignored (not valid map points).
     */
    public function currentLocationEvent(): ?TrackingEvent
    {
        return $this->trackingEvents()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->reorder()->orderByDesc('occurred_at')->orderByDesc('id')
            ->first();
    }

    // ---- query scopes ----------------------------------------------------

    /** Customers only ever see their own shipments; staff see everything. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isCustomer() ? $query->where('customer_id', $user->id) : $query;
    }

    /**
     * SQL version of the delay rule in EtaService (keep both in sync):
     *  - not finished: ETA later than expected, or expected time already passed
     *  - delivered: delivered after the expected arrival
     */
    public function scopeDelayed(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();
        $finished = [ShipmentStatus::Delivered->value, ShipmentStatus::Cancelled->value];

        return $query->where(function (Builder $q) use ($now, $finished) {
            $q->where(function (Builder $q) use ($now, $finished) {
                $q->whereNotIn('current_status', $finished)
                    ->where(function (Builder $q) use ($now) {
                        $q->whereColumn('estimated_arrival_at', '>', 'expected_arrival_at')
                            ->orWhere('expected_arrival_at', '<', $now);
                    });
            })->orWhere(function (Builder $q) {
                $q->where('current_status', ShipmentStatus::Delivered->value)
                    ->whereColumn('delivered_at', '>', 'expected_arrival_at');
            });
        });
    }

    public function scopeOnTime(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $delayedIds = static::query()->delayed($now)->select('shipments.id');

        return $query->where('current_status', '!=', ShipmentStatus::Cancelled->value)
            ->whereNotIn('shipments.id', $delayedIds);
    }

    /**
     * Search + filter + sort used by BOTH the web list and the REST API.
     *
     * @param  array<string, mixed>  $f
     */
    public function scopeFilter(Builder $query, array $f): Builder
    {
        if (filled($f['q'] ?? null)) {
            $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($f['q']));
            $query->where('shipment_number', 'like', "%{$term}%");
        }
        if (filled($f['status'] ?? null)) {
            $query->where('current_status', $f['status']);
        }
        foreach (['carrier_id', 'origin_id', 'destination_id', 'customer_id'] as $col) {
            if (filled($f[$col] ?? null)) {
                $query->where($col, $f[$col]);
            }
        }
        if (filled($f['date_from'] ?? null)) {
            $query->whereDate('expected_departure_at', '>=', $f['date_from']);
        }
        if (filled($f['date_to'] ?? null)) {
            $query->whereDate('expected_departure_at', '<=', $f['date_to']);
        }
        if (($f['delay'] ?? null) === 'delayed') {
            $query->delayed();
        } elseif (($f['delay'] ?? null) === 'on_time') {
            $query->onTime();
        }

        $sort = in_array($f['sort'] ?? null, self::SORTABLE, true) ? $f['sort'] : 'created_at';
        $dir = strtolower((string) ($f['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $dir)->orderBy('id', 'desc');
    }

    public function hasActiveException(): bool
    {
        return $this->exceptions()
            ->whereIn('status', [ExceptionStatus::Open->value, ExceptionStatus::Investigating->value])
            ->exists();
    }
}

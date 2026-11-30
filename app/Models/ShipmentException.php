<?php

namespace App\Models;

use App\Enums\ExceptionStatus;
use App\Enums\ExceptionType;
use App\Enums\Severity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentException extends Model
{
    use HasFactory;

    protected $table = 'shipment_exceptions';

    protected $fillable = [
        'shipment_id', 'type', 'severity', 'status', 'description', 'resolution_notes',
        'detected_at', 'resolved_at', 'reported_by', 'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => ExceptionType::class,
            'severity' => Severity::class,
            'status' => ExceptionStatus::class,
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', [ExceptionStatus::Open->value, ExceptionStatus::Investigating->value]);
    }

    /** Hours between detection and resolution (null while unresolved). */
    public function resolutionHours(): ?float
    {
        if (! $this->resolved_at) {
            return null;
        }

        return round(($this->resolved_at->getTimestamp() - $this->detected_at->getTimestamp()) / 3600, 1);
    }
}

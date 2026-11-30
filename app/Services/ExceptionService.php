<?php

namespace App\Services;

use App\Enums\EventType;
use App\Enums\ExceptionStatus;
use App\Enums\Severity;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExceptionService
{
    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notify,
    ) {}

    /**
     * Report an exception: store it with its detection time, add an exception event to the
     * timeline (at the last known position) and notify people.
     *
     * @param  array<string, mixed>  $data
     */
    public function report(Shipment $shipment, array $data, User $actor): ShipmentException
    {
        if ($shipment->current_status === ShipmentStatus::Cancelled) {
            throw ValidationException::withMessages(['shipment' => __('Pengecualian tidak bisa dilaporkan pada pengiriman yang dibatalkan.')]);
        }

        return DB::transaction(function () use ($shipment, $data, $actor) {
            $detectedAt = ! empty($data['detected_at']) ? Carbon::parse($data['detected_at']) : now();
            if ($detectedAt->greaterThan(now()->addMinutes((int) config('cargotrace.event_clock_skew_minutes')))) {
                throw ValidationException::withMessages(['detected_at' => __('Waktu deteksi tidak boleh di masa depan.')]);
            }

            $exception = $shipment->exceptions()->create([
                'type' => $data['type'],
                'severity' => $data['severity'],
                'status' => ExceptionStatus::Open,
                'description' => $data['description'],
                'detected_at' => $detectedAt,
                'reported_by' => $actor->id,
            ]);

            $this->timelineEvent($shipment, EventType::ExceptionReported, "{$exception->type->label()}: {$exception->description}", $detectedAt, $actor);

            $this->audit->log('exception.reported', $exception, $actor, null, $exception->only(['shipment_id', 'type', 'severity', 'status']));

            $label = $exception->type->label();
            $this->notify->shipmentEvent($shipment, 'Pengecualian dilaporkan', __(':label pada pengiriman :n.', ['label' => $label, 'n' => $shipment->shipment_number]));
            if ($exception->severity === Severity::High) {
                $this->notify->alertStaff($shipment, 'Pengecualian tingkat tinggi', __(':label pada :n perlu perhatian.', ['label' => $label, 'n' => $shipment->shipment_number]));
            }

            return $exception->load('shipment');
        });
    }

    /**
     * Move an exception through OPEN → INVESTIGATING → RESOLVED.
     * RESOLVED stores resolved_at/resolved_by and requires resolution notes.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ShipmentException $exception, array $data, User $actor): ShipmentException
    {
        return DB::transaction(function () use ($exception, $data, $actor) {
            $old = $exception->only(['status', 'severity', 'resolution_notes']);

            if ($exception->status === ExceptionStatus::Resolved) {
                throw ValidationException::withMessages(['status' => __('Pengecualian yang sudah selesai tidak bisa diubah lagi.')]);
            }

            if (! empty($data['status'])) {
                $next = ExceptionStatus::from($data['status']);
                if ($next !== $exception->status) {
                    if (! $exception->status->canTransitionTo($next)) {
                        $allowed = implode(', ', array_map(fn ($s) => $s->value, $exception->status->allowedNext()));
                        throw ValidationException::withMessages([
                            'status' => __('Perpindahan status pengecualian tidak valid :from → :to. Yang diizinkan: :allowed.', ['from' => $exception->status->value, 'to' => $next->value, 'allowed' => $allowed]),
                        ]);
                    }
                    if ($next === ExceptionStatus::Resolved && blank($data['resolution_notes'] ?? $exception->resolution_notes)) {
                        throw ValidationException::withMessages(['resolution_notes' => __('Catatan penyelesaian wajib diisi untuk menyelesaikan pengecualian.')]);
                    }
                    $exception->status = $next;
                    if ($next === ExceptionStatus::Resolved) {
                        $exception->resolved_at = now();
                        $exception->resolved_by = $actor->id;
                    }
                }
            }

            foreach (['severity', 'resolution_notes', 'description'] as $field) {
                if (! empty($data[$field])) {
                    $exception->{$field} = $data[$field];
                }
            }
            $exception->save();

            $shipment = $exception->shipment;
            if ($exception->wasChanged('status') && $exception->status === ExceptionStatus::Resolved) {
                $this->timelineEvent($shipment, EventType::ExceptionResolved, "{$exception->type->label()} selesai: {$exception->resolution_notes}", now(), $actor);
                $this->notify->shipmentEvent($shipment, 'Pengecualian selesai', __(':label pada :n sudah diselesaikan.', ['label' => $exception->type->label(), 'n' => $shipment->shipment_number]));
            }

            $this->audit->log('exception.updated', $exception, $actor, $old, $exception->only(['status', 'severity', 'resolution_notes']));

            return $exception->fresh('shipment');
        });
    }

    /** Adds an exception event to the timeline, at the shipment's last known position. */
    private function timelineEvent(Shipment $shipment, EventType $type, string $text, Carbon $at, User $actor): void
    {
        $last = $shipment->currentLocationEvent();
        $shipment->trackingEvents()->create([
            'event_type' => $type,
            'status' => $shipment->current_status,
            'location_id' => $last?->location_id,
            'location_name' => $last?->location_name,
            'latitude' => $last?->latitude,
            'longitude' => $last?->longitude,
            'description' => $text,
            'is_exception' => true,
            'occurred_at' => $at,
            'created_by' => $actor->id,
        ]);
    }
}

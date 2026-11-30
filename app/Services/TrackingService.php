<?php

namespace App\Services;

use App\Enums\EventType;
use App\Enums\ShipmentStatus;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrackingService
{
    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notify,
    ) {}

    /**
     * Append a tracking event. Rules enforced here (backend, always):
     *  1. a finished shipment (DELIVERED / CANCELLED) accepts no more events
     *  2. a STATUS_CHANGE must be a valid transition (see ShipmentStatus)
     *  3. occurred_at is not in the future and not older than the latest event
     *  4. old events are never edited - history only grows
     *
     * @param  array<string, mixed>  $data
     */
    public function addEvent(Shipment $shipment, array $data, User $actor): TrackingEvent
    {
        return DB::transaction(function () use ($shipment, $data, $actor) {
            // Lock the row so two operators cannot race each other into an invalid state.
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            $type = EventType::from($data['event_type']);
            $occurredAt = Carbon::parse($data['occurred_at']);

            $this->assertShipmentOpen($shipment);
            $this->assertChronological($shipment, $occurredAt);

            $oldStatus = $shipment->current_status;
            $newStatus = $oldStatus;

            if ($type === EventType::StatusChange) {
                $newStatus = ShipmentStatus::from($data['status'] ?? '');
                $this->assertTransition($oldStatus, $newStatus);
            } elseif ($type === EventType::LocationUpdate
                && ! in_array($oldStatus, [ShipmentStatus::PickedUp, ShipmentStatus::InTransit], true)) {
                throw ValidationException::withMessages([
                    'event_type' => __('Pembaruan lokasi hanya bisa dilakukan saat pengiriman berstatus PICKED_UP atau IN_TRANSIT.'),
                ]);
            }

            [$locationId, $locationName, $lat, $lng] = $this->resolveLocation($data);

            $event = $shipment->trackingEvents()->create([
                'event_type' => $type,
                'status' => $newStatus,
                'location_id' => $locationId,
                'location_name' => $locationName,
                'latitude' => $lat,
                'longitude' => $lng,
                'description' => $data['description'] ?? null,
                'is_exception' => false,
                'occurred_at' => $occurredAt,
                'created_by' => $actor->id,
            ]);

            $changes = [];
            if ($newStatus !== $oldStatus) {
                $changes['current_status'] = $newStatus;
                if ($newStatus === ShipmentStatus::PickedUp) {
                    $changes['actual_departure_at'] = $occurredAt;
                }
                if ($newStatus === ShipmentStatus::Delivered) {
                    $changes['delivered_at'] = $occurredAt;
                }
            }
            if (! empty($data['estimated_arrival_at'])) {
                $changes['estimated_arrival_at'] = Carbon::parse($data['estimated_arrival_at']);
            }
            if ($changes) {
                $shipment->forceFill($changes)->save();
            }

            $this->audit->log('tracking.added', $shipment, $actor, ['current_status' => $oldStatus], [
                'event_id' => $event->id, 'event_type' => $type, 'current_status' => $newStatus,
            ]);

            if ($newStatus !== $oldStatus) {
                $this->notify->shipmentEvent($shipment, 'Status diperbarui', __('Pengiriman :n sekarang :s.', ['n' => $shipment->shipment_number, 's' => $newStatus->label()]));
            } elseif (isset($changes['estimated_arrival_at'])) {
                $this->notify->shipmentEvent($shipment, 'ETA berubah', __('Perkiraan tiba baru untuk :n: :t.', ['n' => $shipment->shipment_number, 't' => $shipment->estimated_arrival_at->format('d M Y H:i')]));
            }

            return $event->load(['location', 'creator']);
        });
    }

    public function assertShipmentOpen(Shipment $shipment): void
    {
        if ($shipment->current_status->isTerminal()) {
            throw ValidationException::withMessages([
                'shipment' => __('Pengiriman berstatus :s; peristiwa pelacakan tidak bisa ditambah lagi.', ['s' => $shipment->current_status->value]),
            ]);
        }
    }

    public function assertTransition(ShipmentStatus $from, ShipmentStatus $to): void
    {
        if (! $from->canTransitionTo($to)) {
            $allowed = $from->allowedNext() ? implode(', ', array_map(fn ($s) => $s->value, $from->allowedNext())) : __('tidak ada (status akhir)');

            throw ValidationException::withMessages([
                'status' => __('Perpindahan status tidak valid :from → :to. Yang diizinkan dari :from: :allowed.', ['from' => $from->value, 'to' => $to->value, 'allowed' => $allowed]),
            ]);
        }
    }

    private function assertChronological(Shipment $shipment, Carbon $occurredAt): void
    {
        $skew = (int) config('cargotrace.event_clock_skew_minutes');
        if ($occurredAt->greaterThan(now()->addMinutes($skew))) {
            throw ValidationException::withMessages(['occurred_at' => __('Waktu kejadian tidak boleh di masa depan.')]);
        }

        $latest = $shipment->trackingEvents()->reorder()->orderByDesc('occurred_at')->first();
        if ($latest && $occurredAt->lessThan($latest->occurred_at)) {
            throw ValidationException::withMessages([
                'occurred_at' => __('Waktu kejadian tidak boleh lebih awal dari peristiwa terakhir (:t).', ['t' => $latest->occurred_at->format('Y-m-d H:i')]),
            ]);
        }
    }

    /**
     * A location can be picked from the master list and/or typed as coordinates.
     * Explicit coordinates win; otherwise the chosen location's coordinates are copied,
     * so history stays correct even if the master record changes later.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: ?string, 2: ?float, 3: ?float}
     */
    private function resolveLocation(array $data): array
    {
        $location = ! empty($data['location_id']) ? Location::find($data['location_id']) : null;

        $lat = isset($data['latitude']) && $data['latitude'] !== '' ? (float) $data['latitude'] : $location?->latitude;
        $lng = isset($data['longitude']) && $data['longitude'] !== '' ? (float) $data['longitude'] : $location?->longitude;
        $name = ! empty($data['location_name']) ? $data['location_name'] : $location?->name;

        return [$location?->id, $name, $lat, $lng];
    }
}

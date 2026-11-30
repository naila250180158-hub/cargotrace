<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notify,
    ) {}

    /**
     * Create a shipment with its items in ONE database transaction.
     * The status always starts as CREATED - the client cannot choose it.
     *
     * @param  array<string, mixed>  $data  validated data (incl. `items`)
     */
    public function create(array $data, User $actor): Shipment
    {
        return DB::transaction(function () use ($data, $actor) {
            $items = $data['items'] ?? [];
            unset($data['items'], $data['current_status']);

            $shipment = Shipment::create($data + [
                'shipment_number' => $this->nextNumber(),
                'created_by' => $actor->id,
                'estimated_arrival_at' => $data['estimated_arrival_at'] ?? $data['expected_arrival_at'],
                'current_status' => ShipmentStatus::Created,
            ]);
            if ($shipment->assigned_operator_id === null && $actor->isOperator()) {
                $shipment->forceFill(['assigned_operator_id' => $actor->id])->save();
            }

            $shipment->items()->createMany($items);

            $this->audit->log('shipment.created', $shipment, $actor, null, $shipment->only([
                'shipment_number', 'customer_id', 'carrier_id', 'origin_id', 'destination_id', 'current_status',
            ]));
            $this->notify->shipmentEvent($shipment, 'Pengiriman dibuat', __('Pengiriman :n dibuat untuk Anda.', ['n' => $shipment->shipment_number]));

            return $shipment->load(['items', 'carrier', 'origin', 'destination', 'customer']);
        });
    }

    /**
     * Update the editable business fields. The status is NOT editable here:
     * it only changes through TrackingService (so transitions are validated).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Shipment $shipment, array $data, User $actor): Shipment
    {
        return DB::transaction(function () use ($shipment, $data, $actor) {
            if ($shipment->current_status->isTerminal()) {
                throw ValidationException::withMessages([
                    'shipment' => __('Pengiriman berstatus :s tidak bisa diubah lagi.', ['s' => $shipment->current_status->label()]),
                ]);
            }

            unset($data['current_status'], $data['shipment_number'], $data['created_by']);
            $items = $data['items'] ?? null;
            unset($data['items']);

            $old = $shipment->only(array_keys($data));
            $etaBefore = $shipment->estimated_arrival_at;

            $shipment->fill($data)->save();

            if ($items !== null) {
                $shipment->items()->delete();
                $shipment->items()->createMany($items);
            }

            $this->audit->log('shipment.updated', $shipment, $actor, $old, $shipment->only(array_keys($data)));

            if ($etaBefore && ! $etaBefore->equalTo($shipment->estimated_arrival_at)) {
                $this->notify->shipmentEvent($shipment, 'ETA berubah', __('Perkiraan tiba baru untuk :n: :t.', ['n' => $shipment->shipment_number, 't' => $shipment->estimated_arrival_at->format('d M Y H:i')]));
            }

            return $shipment->load(['items', 'carrier', 'origin', 'destination', 'customer']);
        });
    }

    /**
     * Soft delete. Only a shipment that has not started (CREATED) can be deleted;
     * anything with real history must be cancelled, not erased.
     */
    public function delete(Shipment $shipment, User $actor): void
    {
        if ($shipment->current_status !== ShipmentStatus::Created) {
            throw ValidationException::withMessages([
                'shipment' => __('Hanya pengiriman berstatus CREATED yang bisa dihapus. Batalkan pengiriman sebagai gantinya.'),
            ]);
        }

        DB::transaction(function () use ($shipment, $actor) {
            $this->audit->log('shipment.deleted', $shipment, $actor, $shipment->only(['shipment_number', 'current_status']), null);
            $shipment->delete();
        });
    }

    /** Unique, human readable number: CT-20261028-AB12 */
    private function nextNumber(): string
    {
        do {
            $number = 'CT-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));
        } while (Shipment::withTrashed()->where('shipment_number', $number)->exists());

        return $number;
    }
}

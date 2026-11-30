<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\User;
use App\Notifications\ShipmentNotification;

/** In-app (database) notifications; e-mail is added when CARGO_EMAIL_NOTIFICATIONS=true. */
class NotificationService
{
    /** Tell the owning customer about something on their shipment. */
    public function shipmentEvent(Shipment $shipment, string $title, string $message): void
    {
        $customer = $shipment->customer ?? User::find($shipment->customer_id);
        $customer?->notify(new ShipmentNotification($title, $message, $shipment->id, $shipment->shipment_number));
    }

    /** Tell the assigned operator + all admins (used for HIGH severity exceptions). */
    public function alertStaff(Shipment $shipment, string $title, string $message): void
    {
        $recipients = User::query()->where('role', 'admin')->get();
        if ($shipment->assignedOperator) {
            $recipients->push($shipment->assignedOperator);
        }

        foreach ($recipients->unique('id') as $user) {
            $user->notify(new ShipmentNotification($title, $message, $shipment->id, $shipment->shipment_number));
        }
    }
}

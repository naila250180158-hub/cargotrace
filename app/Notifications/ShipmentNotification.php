<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ShipmentNotification extends Notification
{
    public function __construct(
        public string $title,
        public string $message,
        public int $shipmentId,
        public string $shipmentNumber,
    ) {}

    /** In-app (database) always; e-mail only when CARGO_EMAIL_NOTIFICATIONS=true. */
    public function via(object $notifiable): array
    {
        return config('cargotrace.email_notifications') ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('CargoTrace: '.__($this->title))
            ->greeting(__('Halo :name,', ['name' => $notifiable->name]))
            ->line($this->message)
            ->action(__('Lihat pengiriman'), url("/shipments/{$this->shipmentId}"));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'shipment_id' => $this->shipmentId,
            'shipment_number' => $this->shipmentNumber,
        ];
    }
}

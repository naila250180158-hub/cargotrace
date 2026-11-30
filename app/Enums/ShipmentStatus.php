<?php

namespace App\Enums;

/**
 * Shipment lifecycle. The allowed transitions live HERE, in one place, and are
 * enforced by TrackingService - never by trusting the browser.
 *
 *   CREATED -> BOOKED -> PICKED_UP -> IN_TRANSIT -> DELIVERED
 *   CREATED / BOOKED may also go to CANCELLED.
 *   DELIVERED and CANCELLED are terminal (no way back).
 */
enum ShipmentStatus: string
{
    case Created = 'CREATED';
    case Booked = 'BOOKED';
    case PickedUp = 'PICKED_UP';
    case InTransit = 'IN_TRANSIT';
    case Delivered = 'DELIVERED';
    case Cancelled = 'CANCELLED';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Created => [self::Booked, self::Cancelled],
            self::Booked => [self::PickedUp, self::Cancelled],
            self::PickedUp => [self::InTransit],
            self::InTransit => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedNext() === [];
    }

    public function label(): string
    {
        return __(match ($this) {
            self::Created => 'Dibuat',
            self::Booked => 'Dipesan',
            self::PickedUp => 'Diambil',
            self::InTransit => 'Dalam perjalanan',
            self::Delivered => 'Terkirim',
            self::Cancelled => 'Dibatalkan',
        });
    }

    public function color(): string
    {
        return match ($this) {
            self::Created => 'bg-slate-100 text-slate-700',
            self::Booked => 'bg-sky-100 text-sky-700',
            self::PickedUp => 'bg-indigo-100 text-indigo-700',
            self::InTransit => 'bg-amber-100 text-amber-800',
            self::Delivered => 'bg-emerald-100 text-emerald-700',
            self::Cancelled => 'bg-rose-100 text-rose-700',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}

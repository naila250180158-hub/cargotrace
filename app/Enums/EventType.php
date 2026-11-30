<?php

namespace App\Enums;

enum EventType: string
{
    case StatusChange = 'STATUS_CHANGE';
    case LocationUpdate = 'LOCATION_UPDATE';
    case Note = 'NOTE';
    case ExceptionReported = 'EXCEPTION_REPORTED';
    case ExceptionResolved = 'EXCEPTION_RESOLVED';

    public function isException(): bool
    {
        return in_array($this, [self::ExceptionReported, self::ExceptionResolved], true);
    }

    public function label(): string
    {
        return __(match ($this) {
            self::StatusChange => 'Perubahan status',
            self::LocationUpdate => 'Pembaruan lokasi',
            self::Note => 'Catatan',
            self::ExceptionReported => 'Pengecualian dilaporkan',
            self::ExceptionResolved => 'Pengecualian selesai',
        });
    }

    /**
     * Event types an operator may post by hand (exceptions have their own flow).
     *
     * @return list<string>
     */
    public static function manualValues(): array
    {
        return [self::StatusChange->value, self::LocationUpdate->value, self::Note->value];
    }
}

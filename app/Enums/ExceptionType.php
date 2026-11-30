<?php

namespace App\Enums;

enum ExceptionType: string
{
    case CustomsHold = 'CUSTOMS_HOLD';
    case WeatherDelay = 'WEATHER_DELAY';
    case PortCongestion = 'PORT_CONGESTION';
    case Damaged = 'DAMAGED';
    case Misrouted = 'MISROUTED';
    case DocumentationIssue = 'DOCUMENTATION_ISSUE';

    public function label(): string
    {
        return __(match ($this) {
            self::CustomsHold => 'Tertahan bea cukai (Customs hold)',
            self::WeatherDelay => 'Terlambat karena cuaca',
            self::PortCongestion => 'Kepadatan pelabuhan',
            self::Damaged => 'Barang rusak',
            self::Misrouted => 'Salah rute',
            self::DocumentationIssue => 'Masalah dokumen',
        });
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}

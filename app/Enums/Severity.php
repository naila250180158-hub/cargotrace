<?php

namespace App\Enums;

enum Severity: string
{
    case Low = 'LOW';
    case Medium = 'MEDIUM';
    case High = 'HIGH';

    public function label(): string
    {
        return __(match ($this) {
            self::Low => 'Rendah',
            self::Medium => 'Sedang',
            self::High => 'Tinggi',
        });
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'bg-yellow-100 text-yellow-800',
            self::Medium => 'bg-orange-100 text-orange-800',
            self::High => 'bg-red-100 text-red-700',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}

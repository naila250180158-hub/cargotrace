<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Operator = 'operator';
    case Customer = 'customer';

    public function label(): string
    {
        return __(match ($this) {
            self::Admin => 'Administrator',
            self::Operator => 'Operator Logistik',
            self::Customer => 'Pelanggan',
        });
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}

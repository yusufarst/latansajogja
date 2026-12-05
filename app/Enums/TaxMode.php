<?php

namespace App\Enums;

/** BR-21 project tax modes. */
enum TaxMode: string
{
    case Exclusive = 'exclusive';
    case Inclusive = 'inclusive';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Exclusive => 'Belum termasuk PPN',
            self::Inclusive => 'Sudah termasuk PPN',
            self::None => 'Tanpa PPN',
        };
    }
}

<?php

namespace App\Enums;

/** BR-12 project statuses (docs/03-DATABASE.md §4). */
enum ProjectStatus: string
{
    case Quotation = 'quotation';
    case Active = 'active';
    case Completed = 'completed';
    case CompletedWithNote = 'completed_with_note';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Quotation => 'Penawaran',
            self::Active => 'Berjalan',
            self::Completed => 'Selesai',
            self::CompletedWithNote => 'Selesai dengan catatan',
            self::Cancelled => 'Batal',
        };
    }

    /** Batal and Selesai are closed: no edits through A-PRJ-03 or A-PRJ-04. */
    public function isClosed(): bool
    {
        return in_array($this, [self::Completed, self::CompletedWithNote, self::Cancelled], true);
    }
}

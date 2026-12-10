<?php

namespace App\Domain\Dashboard;

use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * The period of the owner's Beranda (A-DASH-01, docs/04 §8.2): the month, quarter or year to date, and the same
 * elapsed span of the previous period for the comparison, found by moving both ends back by the period's length in
 * calendar months (4 Des → 4 Nov; 4 Des of the quarter → 4 Sep; 4 Des 2026 → 4 Des 2025). The start is also the date
 * of the position the running projects and the receivable are compared with.
 */
final readonly class Period
{
    public const LABELS = ['bulan' => 'Bulan ini', 'kuartal' => 'Kuartal ini', 'tahun' => 'Tahun ini'];

    private const MONTHS = ['bulan' => 1, 'kuartal' => 3, 'tahun' => 12];

    public function __construct(
        public string $key,
        public string $from,
        public string $to,
        public string $previousFrom,
        public string $previousTo,
    ) {}

    /** An unknown key falls back to the default, `bulan`, like every list filter. */
    public static function resolve(?string $key, ?string $today = null): self
    {
        $key = array_key_exists((string) $key, self::LABELS) ? (string) $key : 'bulan';
        $now = CarbonImmutable::createFromFormat('!Y-m-d', $today ?? BusinessDate::today());
        $start = match ($key) {
            'bulan' => $now->startOfMonth(),
            'kuartal' => $now->setDate($now->year, intdiv($now->month - 1, 3) * 3 + 1, 1),
            default => $now->setDate($now->year, 1, 1),
        };
        $back = self::MONTHS[$key];

        return new self(
            $key,
            $start->toDateString(),
            $now->toDateString(),
            $start->subMonthsNoOverflow($back)->toDateString(),
            $now->subMonthsNoOverflow($back)->toDateString(),
        );
    }

    /** The first instant of the start date in WIB, for comparing it with a timestamp. */
    public function startsAt(): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->from, BusinessDate::TIMEZONE)->startOfDay()->toIso8601String();
    }

    /** @return array{key: string, label: string, from: string, to: string, previous_from: string, previous_to: string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => self::LABELS[$this->key], 'from' => $this->from, 'to' => $this->to,
            'previous_from' => $this->previousFrom, 'previous_to' => $this->previousTo];
    }
}

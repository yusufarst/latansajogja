<?php

namespace App\Domain\Dashboard;

use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * The period of the owner's Beranda (A-DASH-01, docs/04 §8.2, docs/DASHBOARD-DATA-CONTRACTS.md §2).
 *
 * Every period is a pair of inclusive business dates in Asia/Jakarta (`from` … `to`, both counted). Date columns are
 * compared with `between from and to`; timestamps are compared half-open in UTC, `[startsAt(), endsBefore())`, where
 * both instants are the start of a WIB day. Presets:
 *
 * - `bulan`, `kuartal`, `tahun`: the month, quarter or year to date. The comparison is the same elapsed span of the
 *   previous period, found by moving both ends back by the period's length in calendar months (4 Des → 4 Nov; 4 Des of
 *   the quarter → 4 Sep; 4 Des 2026 → 4 Des 2025).
 * - `bulan_lalu`, `tahun_lalu`: the whole previous month or year, compared with the whole one before it.
 * - `hari_ini`, `kemarin`, `7_hari`, `30_hari` (both ending today, today included) and `kustom` (`dari`, `sampai`):
 *   compared with the window of the same number of days that ends the day before `from`.
 *
 * An unknown key falls back to the default, `bulan`, like every list filter. An invalid custom range also falls back
 * to `bulan`, and carries an Indonesian `error` plus the dates the user asked for, so the page can show both.
 */
final readonly class Period
{
    /** The three presets of the current period toolbar (kept as `options` for the current page). */
    public const LABELS = ['bulan' => 'Bulan ini', 'kuartal' => 'Kuartal ini', 'tahun' => 'Tahun ini'];

    /** Every preset, in the order a picker lists them. */
    public const PRESETS = [
        'hari_ini' => 'Hari ini',
        'kemarin' => 'Kemarin',
        '7_hari' => '7 hari terakhir',
        '30_hari' => '30 hari terakhir',
        'bulan' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
        'kuartal' => 'Kuartal ini',
        'tahun' => 'Tahun ini',
        'tahun_lalu' => 'Tahun lalu',
        'kustom' => 'Rentang tanggal',
    ];

    /** The earliest date a custom range may start on. */
    public const MIN_DATE = '2000-01-01';

    /** The longest custom range, in days (two years, one of them a leap year). */
    public const MAX_DAYS = 731;

    /** Ranges up to this many days are grouped by day; up to {@see self::WEEKLY_DAYS} by ISO week; longer ones by month. */
    public const DAILY_DAYS = 31;

    public const WEEKLY_DAYS = 92;

    private const MONTHS = ['bulan' => 1, 'kuartal' => 3, 'tahun' => 12];

    /**
     * @param  array{from: string|null, to: string|null}|null  $requested  the custom dates asked for when they were refused
     */
    public function __construct(
        public string $key,
        public string $from,
        public string $to,
        public string $previousFrom,
        public string $previousTo,
        public ?string $error = null,
        public ?array $requested = null,
    ) {}

    /**
     * @param  string|null  $dari  custom start, `YYYY-MM-DD`, only read for `kustom`
     * @param  string|null  $sampai  custom end, `YYYY-MM-DD`, only read for `kustom`
     */
    public static function resolve(?string $key, ?string $today = null, ?string $dari = null, ?string $sampai = null): self
    {
        $key = array_key_exists((string) $key, self::PRESETS) ? (string) $key : 'bulan';
        $now = self::date($today ?? BusinessDate::today());

        if ($key === 'kustom') {
            return self::custom($dari, $sampai, $now);
        }
        if (isset(self::MONTHS[$key])) {
            return self::toDate($key, $now);
        }

        return match ($key) {
            'hari_ini' => self::window($key, $now, $now),
            'kemarin' => self::window($key, $now->subDay(), $now->subDay()),
            '7_hari' => self::window($key, $now->subDays(6), $now),
            '30_hari' => self::window($key, $now->subDays(29), $now),
            'bulan_lalu' => new self($key,
                $now->startOfMonth()->subMonthNoOverflow()->toDateString(), $now->startOfMonth()->subDay()->toDateString(),
                $now->startOfMonth()->subMonthsNoOverflow(2)->toDateString(), $now->startOfMonth()->subMonthNoOverflow()->subDay()->toDateString()),
            default => new self($key, // tahun_lalu
                sprintf('%04d-01-01', $now->year - 1), sprintf('%04d-12-31', $now->year - 1),
                sprintf('%04d-01-01', $now->year - 2), sprintf('%04d-12-31', $now->year - 2)),
        };
    }

    /** The number of days in the period, both ends counted. */
    public function days(): int
    {
        return (int) self::date($this->from)->diffInDays(self::date($this->to)) + 1;
    }

    /** `day`, `week` (ISO, Monday first) or `month`, by the length of the period. */
    public function granularity(): string
    {
        $days = $this->days();

        return $days <= self::DAILY_DAYS ? 'day' : ($days <= self::WEEKLY_DAYS ? 'week' : 'month');
    }

    /** The first instant of the start date in WIB, for comparing it with a timestamp (inclusive). */
    public function startsAt(): string
    {
        return self::instant($this->from);
    }

    /** The first instant of the day after the end date in WIB: timestamps must be strictly before it (exclusive). */
    public function endsBefore(): string
    {
        return self::instant(self::date($this->to)->addDay()->toDateString());
    }

    /**
     * The consecutive buckets of a date range at a granularity, each clipped to the range, both ends inclusive.
     *
     * @return list<array{from: string, to: string}>
     */
    public static function buckets(string $from, string $to, string $granularity): array
    {
        $end = self::date($to);
        $cursor = self::date($from);
        $out = [];
        while ($cursor->lte($end)) {
            $last = match ($granularity) {
                'day' => $cursor,
                'week' => $cursor->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay(),
                default => $cursor->endOfMonth()->startOfDay(),
            };
            $last = $last->gt($end) ? $end : $last;
            $out[] = ['from' => $cursor->toDateString(), 'to' => $last->toDateString()];
            $cursor = $last->addDay();
        }

        return $out;
    }

    /**
     * @return array{key: string, label: string, from: string, to: string, previous_from: string, previous_to: string,
     *     days: int, granularity: string, error: string|null, requested: array{from: string|null, to: string|null}|null}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->key === 'semua' ? 'Semua waktu' : self::PRESETS[$this->key], 'from' => $this->from, 'to' => $this->to,
            'previous_from' => $this->previousFrom, 'previous_to' => $this->previousTo,
            'days' => $this->days(), 'granularity' => $this->granularity(), 'error' => $this->error, 'requested' => $this->requested];
    }

    /** The limits a custom-range picker must respect. @return array{min: string, max: string, max_days: int} */
    public static function bounds(?string $today = null): array
    {
        return ['min' => self::MIN_DATE, 'max' => $today ?? BusinessDate::today(), 'max_days' => self::MAX_DAYS];
    }

    private static function toDate(string $key, CarbonImmutable $now): self
    {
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

    /** A window compared with the window of the same length that ends the day before it starts. */
    private static function window(string $key, CarbonImmutable $from, CarbonImmutable $to, ?string $error = null, ?array $requested = null): self
    {
        $days = (int) $from->diffInDays($to) + 1;

        return new self($key, $from->toDateString(), $to->toDateString(),
            $from->subDays($days)->toDateString(), $from->subDay()->toDateString(), $error, $requested);
    }

    private static function custom(?string $dari, ?string $sampai, CarbonImmutable $now): self
    {
        $from = self::parse($dari);
        $to = self::parse($sampai);
        $error = match (true) {
            $from === null || $to === null => 'Isi tanggal awal dan tanggal akhir yang valid.',
            $from->gt($to) => 'Tanggal awal tidak boleh setelah tanggal akhir.',
            $to->gt($now) => 'Tanggal akhir tidak boleh setelah hari ini.',
            $from->lt(self::date(self::MIN_DATE)) => 'Tanggal awal paling awal 01-01-2000.',
            (int) $from->diffInDays($to) + 1 > self::MAX_DAYS => 'Rentang paling panjang '.self::MAX_DAYS.' hari (2 tahun).',
            default => null,
        };
        if ($error !== null) {
            $fallback = self::toDate('bulan', $now);

            return new self($fallback->key, $fallback->from, $fallback->to, $fallback->previousFrom, $fallback->previousTo,
                $error, ['from' => $dari, 'to' => $sampai]);
        }

        return self::window('kustom', $from, $to);
    }

    /** A strict `YYYY-MM-DD` calendar date, else null (2026-02-30 and 26-1-1 are refused). */
    private static function parse(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) ? self::date($value) : null;
    }

    private static function date(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $value);
    }

    private static function instant(string $date): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, BusinessDate::TIMEZONE)->startOfDay()->toIso8601String();
    }
}

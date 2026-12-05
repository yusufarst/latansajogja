<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Server-side list paging for P-LIST pages: 25 rows, state in the query string (COMMON-STANDARD §5.4). */
final class Listing
{
    public const PER_PAGE = 25;

    /** A LIKE pattern for a search term with `%`, `_` and `\` escaped. */
    public static function like(string $term): string
    {
        return '%'.addcslashes(mb_strtolower(trim($term)), '%_\\').'%';
    }

    /**
     * @param  callable(mixed): array<string, mixed>  $map
     * @return array{data: list<array<string, mixed>>, meta: array{from: int|null, to: int|null, total: int, current_page: int, last_page: int}}
     */
    public static function page(Builder $query, Request $request, callable $map): array
    {
        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        return [
            'data' => array_values(array_map($map, $page->items())),
            'meta' => [
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ];
    }

    /** `aktif` (default), `nonaktif` or `semua`. */
    public static function status(Request $request): string
    {
        $status = (string) $request->query('status', 'aktif');

        return in_array($status, ['aktif', 'nonaktif', 'semua'], true) ? $status : 'aktif';
    }

    public static function applyStatus(Builder $query, string $status): void
    {
        if ($status !== 'semua') {
            $query->where('is_active', $status === 'aktif');
        }
    }
}

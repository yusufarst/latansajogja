<?php

namespace App\Domain\Imports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Clients and suppliers: no code, so a row is matched by name only (docs/03-DATABASE.md §3.4). Two stored records of one name
 * are never guessed between, and two rows of one file that name the same record are refused after the first.
 */
abstract class NamedImporter extends Importer
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** @return array<string, array{0: string, 1: string, 2: int|null}> header => [attribute, type, longest]; every header but `Nama` */
    abstract protected function fields(): array;

    /** The noun of the ambiguity reason (`klien`) and the page that fixes it (`Klien`). */
    abstract protected function noun(): array;

    /** @return array<string, mixed> the values a new record starts with when the file gives none */
    protected function defaults(): array
    {
        return [];
    }

    public function plan(array $rows, bool $lock = false): array
    {
        $matches = $this->matches($rows, $lock);
        [$noun, $page] = $this->noun();
        $seen = [];
        $out = [];

        foreach ($rows as ['row' => $number, 'cells' => $cells]) {
            $reasons = [];
            $values = [];
            $name = $cells['Nama'] ?? null;
            if ($name === null) {
                $reasons[] = self::required('Nama');
            } elseif (mb_strlen($name) > self::NAME_MAX) {
                $reasons[] = self::tooLong('Nama', self::NAME_MAX);
            }
            foreach ($this->fields() as $header => [$attribute, $type, $longest]) {
                $cell = $cells[$header] ?? null;
                if ($cell === null) {
                    continue;
                }
                [$clean, $reason] = $this->field($header, $type, $longest, $cell);
                $reason === null ? $values[$attribute] = $clean : $reasons[] = $reason;
            }

            $key = $name !== null && mb_strlen($name) <= self::NAME_MAX ? self::key($name) : null;
            $match = null;
            if ($key !== null) {
                $found = $matches[$key] ?? [];
                if (count($found) > 1) {
                    $reasons[] = self::reason('ambiguous', ['jenis' => $noun, 'halaman' => $page]);
                } elseif (isset($seen[$key])) {
                    $reasons[] = self::reason('same_row', ['baris' => $seen[$key]]);
                } else {
                    $match = $found[0] ?? null;
                }
                if ($reasons === []) {
                    $seen[$key] = $number;
                }
            }
            if ($match === null && $name !== null) {
                $values['name'] = $name;
            }

            $out[] = self::planned($number, $cells, $match?->name ?? $name ?? '', null, $reasons, $match, $values);
        }

        return $out;
    }

    public function write(array $planned, int $userId): void
    {
        /** @var Model|null $match */
        $match = $planned['match'];
        if ($match === null) {
            $model = $this->model();
            $model::query()->create([...$this->defaults(), ...$planned['values'], 'is_active' => true]);

            return;
        }
        $match->fill($planned['values']);
        if ($match->isDirty()) {
            $match->save();
        }
    }

    /**
     * The stored records of the names in the file, grouped by name key, in one query per 1,000 names.
     *
     * @param  list<array{row: int, cells: array<string, string|null>}>  $rows
     * @return array<string, list<Model>>
     */
    private function matches(array $rows, bool $lock): array
    {
        $keys = [];
        foreach ($rows as ['cells' => $cells]) {
            $name = $cells['Nama'] ?? null;
            if ($name !== null && mb_strlen($name) <= self::NAME_MAX) {
                $keys[self::key($name)] = true;
            }
        }
        $model = $this->model();
        $found = [];
        foreach (array_chunk(array_keys($keys), 1000) as $chunk) {
            $query = $model::query()->select('*')->selectRaw(self::keySql().' as import_key')
                ->whereIn(DB::raw(self::keySql()), $chunk)->orderBy('id');
            foreach ($lock ? $query->lock('for no key update')->get() : $query->get() as $record) {
                $found[(string) $record->getAttribute('import_key')][] = $record;
            }
        }

        return $found;
    }

    /** @return array{0: mixed, 1: string|null} the clean value and the reason it is refused */
    private function field(string $header, string $type, ?int $longest, string $cell): array
    {
        if ($longest !== null && mb_strlen($cell) > $longest) {
            return [null, self::tooLong($header, $longest)];
        }

        return match ($type) {
            'npwp' => (function () use ($cell) {
                $digits = preg_replace('/\D+/', '', $cell);

                return preg_match('/^[0-9]{15,16}$/', (string) $digits) === 1 ? [$digits, null] : [null, (string) __('masterdata.npwp_format')];
            })(),
            'email' => Validator::make(['email' => $cell], ['email' => 'email'])->passes() ? [$cell, null] : [null, self::reason('email')],
            'kind' => $this->kind($cell),
            default => [$cell, null],
        };
    }

    /** @return array{0: string|null, 1: string|null} */
    protected function kind(string $cell): array
    {
        return [$cell, null];
    }
}

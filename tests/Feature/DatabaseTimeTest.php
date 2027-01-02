<?php

use Illuminate\Support\Facades\DB;

it('keeps offset-free UTC bindings on the right WIB business day regardless of the host time zone', function () {
    expect(config('app.timezone'))->toBe('UTC');
    foreach (config('database.connections') as $connection) {
        if ($connection['driver'] === 'pgsql') {
            expect($connection['timezone'])->toBe('UTC');
        }
    }
    expect(DB::scalar("SELECT current_setting('TimeZone')"))->toBe('UTC');
    $sql = "SELECT (CAST(? AS timestamptz) AT TIME ZONE 'Asia/Jakarta')::date::text";
    expect(DB::scalar($sql, ['2027-01-01 16:59:59']))->toBe('2027-01-01')
        ->and(DB::scalar($sql, ['2027-01-01 17:00:00']))->toBe('2027-01-02');
});

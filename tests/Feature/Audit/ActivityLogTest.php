<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/* T-AUD-01 (base): entries share the request ID, keep before/after values, and the table is append-only. */

test('the database rejects UPDATE, DELETE and TRUNCATE on the activity table', function () {
    $user = User::factory()->admin()->create();
    $entry = ActivityLog::query()->create(['occurred_at' => now(), 'request_id' => 'uji-12345678', 'user_id' => $user->id, 'action' => 'A-AUTH-01']);

    expect(fn () => DB::table('activity_log')->where('id', $entry->id)->update(['action' => 'diubah']))->toThrow(QueryException::class);
    expect(fn () => DB::table('activity_log')->where('id', $entry->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::statement('truncate activity_log'))->toThrow(QueryException::class);
})->group('T-AUD-01');

test('the entries of one request share its request ID and record the actor and before/after values', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->admin([$company])->create();
    $owner = User::factory()->owner()->create();

    $response = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->withHeaders(['X-Request-Id' => 'permintaan-uji-001'])
        ->patch("/settings/users/{$admin->id}", [
            'company_ids' => [$company->id], 'can_purchases' => false, 'can_profit' => false, 'can_import' => false,
            'can_reports' => true, 'can_stock_adjust' => false, 'version' => $admin->version,
        ]);
    $response->assertRedirect();

    $entry = ActivityLog::query()->where('action', 'A-USR-02')->sole();
    expect($entry->request_id)->toBe('permintaan-uji-001')
        ->and($entry->user_id)->toBe($owner->id)
        ->and($entry->subject_id)->toBe($admin->id)
        ->and($entry->changes)->toEqual(['can_purchases' => [true, false], 'can_reports' => [false, true]]);
})->group('T-AUD-01');

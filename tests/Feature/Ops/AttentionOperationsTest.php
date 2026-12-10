<?php

use App\Domain\Dashboard\Attention;
use App\Models\Company;
use App\Models\User;
use App\Ops\SystemRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| T-OPS-03 (the failure lines) and T-DASH-01: the owner's *Perlu perhatian* carries the backup line (failed, or none in the
| last 26 hours in production) and the newest failed run of any other task, from system_runs (docs/05 §6). These lines are
| system-wide and open no list.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create();
});

function opsAttentionKeys(): array
{
    return array_column(Attention::lines([test()->company->id], []), 'key');
}

function opsRun(string $task, bool $ok, string $finishedAt, ?string $message = null): void
{
    DB::table('system_runs')->insert(['task' => $task, 'started_at' => $finishedAt, 'finished_at' => $finishedAt, 'ok' => $ok, 'message' => $message]);
}

test('T-OPS-03 a failed backup is a line until a later backup succeeds', function () {
    opsRun('backup', true, now()->subHours(30)->toDateTimeString());
    opsRun('backup', false, now()->subHours(2)->toDateTimeString(), 'disk penuh');

    $lines = collect(Attention::lines([$this->company->id], []))->keyBy('key');
    expect($lines->keys()->all())->toBe(['backup_failed'])
        ->and($lines['backup_failed'])->toMatchArray(['text' => 'Cadangan terakhir gagal', 'count' => 1, 'amount' => null, 'href' => null]);

    opsRun('backup', true, now()->subHour()->toDateTimeString());
    expect(opsAttentionKeys())->toBe([]);
})->group('T-OPS-03');

test('T-OPS-03 outside production a missing backup is not a line; in production none in 26 hours is', function () {
    expect(app()->isProduction())->toBeFalse()->and(opsAttentionKeys())->toBe([]);

    app()['env'] = 'production';
    $line = Attention::lines([$this->company->id], [])[0];
    expect($line)->toMatchArray(['key' => 'backup_missing', 'text' => 'Belum ada cadangan dalam 26 jam terakhir', 'href' => null]);

    opsRun('backup', true, now()->subHours(27)->toDateTimeString());
    expect(opsAttentionKeys())->toBe(['backup_missing']);

    opsRun('backup', true, now()->subHours(25)->toDateTimeString());
    expect(opsAttentionKeys())->toBe([]);
    app()['env'] = 'testing';
})->group('T-OPS-03');

test('T-OPS-03 the newest failed run of migration, integrity, prune or the off-site copy is a line; a later success clears it', function () {
    opsRun('migrate', false, now()->subHours(5)->toDateTimeString(), 'x');
    opsRun('integrity', false, now()->subHours(4)->toDateTimeString(), 'y');
    opsRun('prune', true, now()->subHours(3)->toDateTimeString());
    opsRun('offsite_copy', false, now()->subHours(2)->toDateTimeString(), 'z');

    $lines = collect(Attention::lines([$this->company->id], []))->keyBy('key');
    expect($lines->keys()->all())->toBe(['run_failed_migrate', 'run_failed_integrity', 'run_failed_offsite_copy'])
        ->and($lines['run_failed_migrate']['text'])->toBe('Migrasi database terakhir gagal')
        ->and($lines['run_failed_integrity']['text'])->toBe('Pemeriksaan integritas terakhir gagal')
        ->and($lines['run_failed_offsite_copy']['text'])->toBe('Salinan eksternal otomatis terakhir gagal');

    opsRun('migrate', true, now()->subHour()->toDateTimeString());
    // A run still in progress (no finish time) is not a failure either.
    DB::table('system_runs')->insert(['task' => 'integrity', 'started_at' => now()->toDateTimeString()]);
    expect(opsAttentionKeys())->toBe(['run_failed_integrity', 'run_failed_offsite_copy']);
})->group('T-OPS-03');

test('T-OPS-03 the owner sees these lines on Beranda, as text rows that open nothing', function () {
    $owner = User::factory()->owner()->create();
    opsRun('backup', false, now()->subHour()->toDateTimeString(), 'disk penuh');
    opsRun('prune', false, now()->subMinutes(10)->toDateTimeString(), 'x');

    $lines = collect($this->actingAs($owner)->get('/dashboard')->viewData('page')['props']['attention'])->keyBy('key');

    expect($lines['backup_failed'])->toMatchArray(['text' => 'Cadangan terakhir gagal', 'href' => null])
        ->and($lines['run_failed_prune'])->toMatchArray(['text' => 'Pembersihan berkas terakhir gagal', 'href' => null]);
})->group('T-OPS-03');

test('T-OPS-03 system_runs keeps what each task did; failures carry no trace', function () {
    SystemRuns::record('prune', false, SystemRuns::failure(new RuntimeException("first line\nsecond line with secrets")));

    $run = DB::table('system_runs')->sole();
    expect($run->message)->toBe('RuntimeException: first line')->and($run->ok)->toBeFalse();
    expect(SystemRuns::latest()['prune']->message)->toBe('RuntimeException: first line');
})->group('T-OPS-03');

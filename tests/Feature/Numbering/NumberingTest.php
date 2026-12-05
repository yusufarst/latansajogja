<?php

use App\Domain\Numbering\DocumentNumber;
use App\Domain\Numbering\NumberingGuard;
use App\Domain\Numbering\NumberingLocked;
use App\Domain\Numbering\RecordNumber;
use App\Models\ActivityLog;
use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/* T-NUM-02 Issue year, register, restore guard, reconcile and record numbers (BR-33–BR-37, BR-42, BR-101, BR-107). */

beforeEach(fn () => Storage::fake('local'));

/** Simulates the finalize step S6 builds on: draw, register, raise the guard. */
function issue(Company $company, string $type, string $date, int $revision = 0, ?int $sequence = null): array
{
    return DB::transaction(function () use ($company, $type, $date, $revision, $sequence) {
        DocumentNumber::assertDateAllowed($date);
        $sequence ??= DocumentNumber::draw();
        $code = DocumentNumber::CODES[$type];
        $number = DocumentNumber::format($company->code, $code, DocumentNumber::issueYear($date), $sequence);
        DocumentNumber::recordIssued(['company_id' => $company->id, 'number' => $number, 'sequence' => $sequence, 'revision' => $revision,
            'number_code' => $code, 'issue_year' => DocumentNumber::issueYear($date), 'document_date' => $date]);
        NumberingGuard::raise($sequence);

        return [$sequence, $number];
    });
}

test('finalizations across new year continue one sequence with the year of the document date', function () {
    $company = Company::factory()->create(['code' => 'C001']);

    Carbon::setTestNow(Carbon::parse('2026-12-31 23:50', 'Asia/Jakarta'));
    [$a, $first] = issue($company, 'INV', '2026-12-31');
    Carbon::setTestNow(Carbon::parse('2027-01-01 00:10', 'Asia/Jakarta'));
    [$b, $second] = issue($company, 'SJ', '2027-01-01');
    [$c, $late] = issue($company, 'KW', '2026-12-30');

    expect($b)->toBe($a + 1)->and($c)->toBe($b + 1)
        ->and($first)->toEndWith('/INV/2026/'.str_pad((string) $a, 6, '0', STR_PAD_LEFT))
        ->and($second)->toContain('LJ/C001/SJ/2027/')
        ->and($late)->toContain('LJ/C001/KWT/2026/');
    Carbon::setTestNow();
})->group('T-NUM-02');

test('a future document date is refused', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-05 10:00', 'Asia/Jakarta'));
    DocumentNumber::assertDateAllowed('2026-12-05');

    expect(fn () => DocumentNumber::assertDateAllowed('2026-12-06'))->toThrow(InvalidArgumentException::class);
    Carbon::setTestNow();
})->group('T-NUM-02');

test('a revision keeps its number with its own register entry; a void is recorded and the register is append-only', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    [$seq, $number] = issue($company, 'INV', '2026-12-04');
    issue($company, 'INV', '2026-12-04', revision: 1, sequence: $seq);
    DocumentNumber::recordVoided(['company_id' => $company->id, 'number' => $number, 'sequence' => $seq, 'revision' => 1], 'Salah pelanggan');

    expect(DB::table('document_issues')->where('sequence', $seq)->orderBy('id')->pluck('event')->all())->toBe(['issued', 'issued', 'voided'])
        ->and(DocumentNumber::printed($number, 1))->toBe("{$number} (Revisi 1)");

    expect(fn () => DB::transaction(fn () => issue($company, 'INV', '2026-12-04', revision: 1, sequence: $seq)))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('document_issues')->update(['reason' => 'x'])))->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::transaction(fn () => DB::table('document_issues')->delete()))->toThrow(QueryException::class, 'append-only');
})->group('T-NUM-02');

test('numbers are drawn only inside a transaction', function () {
    // RefreshDatabase wraps each test in a transaction; drawing outside any is a programming error.
    DB::rollBack();
    try {
        expect(fn () => DocumentNumber::draw())->toThrow(LogicException::class);
    } finally {
        DB::beginTransaction();
    }
})->group('T-NUM-02');

test('with the guard above the register finalizing is locked until app:numbering-reconcile', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    [$seq] = issue($company, 'INV', '2026-12-04');
    // A restored database lost the last issues while the guard on the volume kept them.
    NumberingGuard::raise($seq + 5);
    Storage::disk('local')->put("documents/{$company->id}/2026/".($seq + 7).'-123-'.str_repeat('a', 64).'.pdf', '%PDF-1.4');
    $product = (int) DB::selectOne("select nextval('product_code_seq') as v")->v;

    expect(NumberingGuard::isLocked())->toBeTrue();
    expect(fn () => issue($company, 'INV', '2026-12-04'))->toThrow(NumberingLocked::class);

    $this->artisan('app:numbering-reconcile', ['--dry-run' => true])->assertSuccessful();
    expect(NumberingGuard::isLocked())->toBeTrue();

    $this->artisan('app:numbering-reconcile', ['--floor' => $seq + 3])
        ->expectsOutputToContain('missing from the register')
        ->assertSuccessful();

    $range = DB::table('document_issues')->where('event', 'reconciled')->sole();
    expect([(int) $range->from_sequence, (int) $range->to_sequence])->toBe([$seq + 1, $seq + 7])
        ->and(NumberingGuard::isLocked())->toBeFalse()
        ->and((int) DB::selectOne("select nextval('product_code_seq') as v")->v)->toBe($product + 1001)
        ->and(ActivityLog::query()->where('action', 'app:numbering-reconcile')->exists())->toBeTrue();

    [$next] = issue($company, 'INV', '2026-12-04');
    expect($next)->toBe($seq + 8);

    $this->artisan('app:numbering-reconcile')->expectsOutputToContain('nothing to reconcile')->assertSuccessful();
})->group('T-NUM-02');

test('a missing guard file is recreated from the register', function () {
    $company = Company::factory()->create(['code' => 'C001']);
    [$seq] = issue($company, 'INV', '2026-12-04');
    Storage::disk('local')->delete(NumberingGuard::PATH);

    expect(NumberingGuard::read())->toBe($seq)->and(NumberingGuard::isLocked())->toBeFalse();
})->group('T-NUM-02');

test('locked finalizing answers 503 NUMBERING_LOCKED to JSON callers', function () {
    request()->headers->set('Accept', 'application/json');
    $json = (new NumberingLocked(9, 3))->render(request());
    expect($json->getStatusCode())->toBe(503)->and($json->getData(true)['error']['code'])->toBe('NUMBERING_LOCKED');
})->group('T-NUM-02');

test('TB, BK, SO and project numbers run per company, type and year without gaps', function () {
    $a = Company::factory()->create(['code' => 'C001']);
    $b = Company::factory()->create(['code' => 'C002']);

    $numbers = DB::transaction(fn () => [
        RecordNumber::stockRecord($a, 'TB', 2026), RecordNumber::stockRecord($a, 'TB', 2026), RecordNumber::stockRecord($a, 'BK', 2026),
        RecordNumber::stockRecord($b, 'TB', 2026), RecordNumber::stockRecord($a, 'TB', 2027), RecordNumber::project($a, 2026),
    ]);

    expect($numbers)->toBe(['TB-C001-2026-0001', 'TB-C001-2026-0002', 'BK-C001-2026-0001', 'TB-C002-2026-0001', 'TB-C001-2027-0001', 'C001-2026-001']);

    // A rolled-back record gives its number back: the counter is gapless.
    try {
        DB::transaction(function () use ($a) {
            RecordNumber::stockRecord($a, 'SO', 2026);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    expect(DB::transaction(fn () => RecordNumber::stockRecord($a, 'SO', 2026)))->toBe('SO-C001-2026-0001');
    expect(fn () => DB::transaction(fn () => RecordNumber::next($a, 'XX', 2026)))->toThrow(LogicException::class);
})->group('T-NUM-02');

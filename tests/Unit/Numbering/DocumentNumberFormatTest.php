<?php

use App\Domain\Numbering\DocumentNumber;

/* T-NUM-02 Number format, issue year from the document date and the revision suffix (BR-33, BR-35, BR-37). */

test('numbers pad to six digits and print a sequence above 999999 in full', function () {
    expect(DocumentNumber::format('C001', 'INV', 2026, 42))->toBe('LJ/C001/INV/2026/000042')
        ->and(DocumentNumber::format('C001', 'KWT', 2027, 1_234_567))->toBe('LJ/C001/KWT/2027/1234567');
})->group('T-NUM-02');

test('the issue year is the year of the document date', function () {
    expect(DocumentNumber::issueYear('2026-12-30'))->toBe(2026)
        ->and(DocumentNumber::issueYear('2027-01-01'))->toBe(2027);
})->group('T-NUM-02');

test('a revision keeps its number and prints "(Revisi n)"', function () {
    expect(DocumentNumber::printed('LJ/C001/INV/2026/000042', 0))->toBe('LJ/C001/INV/2026/000042')
        ->and(DocumentNumber::printed('LJ/C001/INV/2026/000042', 2))->toBe('LJ/C001/INV/2026/000042 (Revisi 2)');
})->group('T-NUM-02');

test('the number codes per document type are fixed', function () {
    expect(DocumentNumber::CODES['NOTA'])->toBe('NT')->and(DocumentNumber::CODES['KW'])->toBe('KWT');
})->group('T-NUM-02');

test('a sequence below 1 is refused', function () {
    DocumentNumber::format('C001', 'INV', 2026, 0);
})->throws(InvalidArgumentException::class)->group('T-NUM-02');

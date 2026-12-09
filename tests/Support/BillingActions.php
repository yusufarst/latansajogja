<?php

namespace Tests\Support;

use App\Models\CompanyBankAccount;
use App\Models\CompanyTaxSetting;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Requests and fixtures of the billing tests (S11), run through the HTTP layer of the current Pest test, which holds the
 * {@see DeliveryScenario} as `$this->s`. The scenario project is worth Rp 20.000.000 (2 laptops, a printer and a service at
 * Rp 5.000.000; PPN 12% of the subtotal when the project is PKP) and its company can sign and has a default bank account.
 */
final class BillingActions
{
    /** Gives the scenario a default bank account and, for a PKP company, the standard PPN settings (BR-20, BR-22). */
    public static function prepare(DeliveryScenario $s, string $mode = 'none'): CompanyBankAccount
    {
        if ($mode !== 'none') {
            self::tax($s, 'exclusive');
            $s->project->forceFill(['tax_mode' => $mode])->save();
        }
        $bank = new CompanyBankAccount(['bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => $s->company->legal_name, 'is_default' => true, 'is_active' => true]);
        $bank->company_id = $s->company->id;
        $bank->save();

        return $bank;
    }

    public static function tax(DeliveryScenario $s, string $mode, string $from = '2026-01-01', string $rate = '12.00', int $numerator = 1, int $denominator = 1): void
    {
        CompanyTaxSetting::query()->forceCreate([
            'company_id' => $s->company->id, 'effective_from' => $from, 'is_pkp' => true, 'ppn_rate' => $rate,
            'dpp_numerator' => $numerator, 'dpp_denominator' => $denominator, 'rounding' => 'half_up', 'created_by' => $s->owner->id,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    public static function create(array $overrides = [], ?DeliveryScenario $s = null): TestResponse
    {
        $s ??= test()->s;

        return test()->post("/projects/{$s->project->id}/invoices", ['kind' => 'full', 'layout' => 'invoice', 'client_uuid' => (string) Str::uuid(), ...$overrides]);
    }

    /** A draft invoice taken from the first request that succeeds. @param  array<string, mixed>  $overrides */
    public static function draft(array $overrides = []): Invoice
    {
        self::create($overrides)->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    public static function document(Invoice $invoice, string $type): ?Document
    {
        return Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->where('type', $type)
            ->orderByDesc('revision')->orderByDesc('id')->first();
    }

    public static function finalizeDocument(Document $document, ?string $uuid = null): TestResponse
    {
        return test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->fresh()->version, 'client_uuid' => $uuid ?? (string) Str::uuid()]);
    }

    /** A draft invoice taken through Finalkan: a final Invoice (or Nota) and a final invoice. @param  array<string, mixed>  $overrides */
    public static function final(array $overrides = []): Invoice
    {
        $invoice = self::draft($overrides);
        $document = self::document($invoice, ($overrides['layout'] ?? 'invoice') === 'nota' ? 'NOTA' : 'INV');
        self::finalizeDocument($document)->assertOk();

        return $invoice->fresh();
    }

    public static function mark(Invoice $invoice, array $data = []): TestResponse
    {
        return test()->post("/invoices/{$invoice->id}/billing", $data);
    }

    /** @param  array<string, mixed>  $overrides */
    public static function pay(Invoice $invoice, array $overrides = []): TestResponse
    {
        return test()->post("/invoices/{$invoice->id}/payments", [
            'client_uuid' => (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => 1_000_000, 'method' => 'tunai', ...$overrides,
        ]);
    }

    public static function lastPayment(): Payment
    {
        return Payment::query()->latest('id')->firstOrFail();
    }
}

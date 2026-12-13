<?php

namespace Tests\Support;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\DeliveryReturn;
use App\Models\Document;
use App\Models\ImportPreview;
use App\Models\Invoice;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\PurchasePayment;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One record of every kind a route parameter can name, owned by a company (T-SEC-01, T-SEC-02): the authorization
 * matrix and the scope matrix call every implemented route with them. Synthetic rows only, built with the models so
 * every trigger and check of the schema applies.
 */
final class MatrixRecords
{
    /**
     * One record per route parameter of the implemented routes: master data for every call, and, for a company, its
     * project, document, upload, purchase, stock records, deliveries, return, invoice and payment.
     *
     * @return array<string, int|string>
     */
    public static function for(?Company $company = null): array
    {
        return (function () use ($company) {
            $client = Client::factory()->create();
            $unit = new ClientUnit(['name' => 'Unit Contoh']);
            $unit->client_id = $client->id;
            $unit->save();
            $contact = new ClientContact(['name' => 'Kontak Contoh', 'roles' => []]);
            $contact->client_id = $client->id;
            $contact->save();

            $records = ['{client}' => $client->id, '{unit}' => $unit->id, '{contact}' => $contact->id,
                '{supplier}' => Supplier::factory()->create()->id, '{product}' => Product::factory()->create()->id,
                // S18: the template kinds of S-54 are fixed words, not records.
                '{kind}' => 'clients', '{report}' => 'receivables'];
            if ($company) {
                $project = Project::factory()->for($company)->withItems([['Barang Contoh', '1', 1000]])->create();
                $records['{project}'] = $project->id;
                $records['{document}'] = Document::query()->create([
                    'company_id' => $company->id, 'project_id' => $project->id, 'type' => 'PNW', 'source_type' => 'project',
                    'source_id' => $project->id, 'lineage_id' => (string) Str::uuid(), 'number_code' => 'PNW',
                    'document_date' => '2026-06-01', 'client_uuid' => (string) Str::uuid(),
                ])->id;
                $records['{attachment}'] = self::attachment($company, $project)->id;
                $purchase = new Purchase(['company_id' => $company->id, 'supplier_id' => $records['{supplier}'], 'status' => 'draft',
                    'tax_mode' => 'none', 'order_date' => '2026-06-01', 'po_title' => 'Purchase Order']);
                $purchase->forceFill(['client_uuid' => (string) Str::uuid()])->save();
                $line = new PurchaseLine(['position' => 1, 'name' => 'Barang Contoh', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => 1000]);
                $line->purchase_id = $purchase->id;
                $line->save();
                $records['{purchase}'] = $purchase->id;
                $record = (new StockRecord)->forceFill([
                    'company_id' => $company->id, 'type' => 'receipt', 'status' => 'posted', 'number' => 'TB-'.$company->code.'-2026-0001',
                    'period_key' => '2026', 'sequence' => 1, 'record_date' => '2026-06-01', 'source' => 'opening',
                    'posted_at' => now(), 'client_uuid' => (string) Str::uuid(),
                ]);
                $record->save();
                $records['{record}'] = $record->id;
                // S12: a count being made (the S-47 routes take a draft count where the S-48 routes take a posted record).
                $records['{count}'] = self::count($company)->id;

                // S9: a sent goods delivery (its routes answer with validation or a no-op, never a 404) and a posted return
                // on a received one.
                $item = ProjectItem::query()->where('project_id', $project->id)->firstOrFail();
                // A delivery is built as a draft with its line and then moves along its states, as the triggers require.
                $make = function (string $status) use ($company, $project, $item): Delivery {
                    $delivery = (new Delivery)->forceFill([
                        'company_id' => $company->id, 'project_id' => $project->id, 'kind' => 'goods', 'status' => 'draft', 'send_date' => '2026-06-01',
                        'address' => 'Alamat Contoh', 'recipient_name' => 'Penerima Contoh', 'client_uuid' => (string) Str::uuid(),
                    ]);
                    $delivery->save();
                    (new DeliveryLine(['position' => 1, 'quantity' => '1', 'source' => 'direct']))->forceFill(['delivery_id' => $delivery->id, 'project_item_id' => $item->id])->save();
                    $delivery->forceFill(['status' => 'sent'])->save();
                    if ($status === 'received') {
                        $delivery->forceFill(['status' => 'received', 'received_date' => '2026-06-02', 'received_by' => 'Penerima Contoh'])->save();
                    }

                    return $delivery;
                };
                $records['{delivery}'] = $make('sent')->id;
                $received = $make('received');
                $return = (new DeliveryReturn)->forceFill([
                    'company_id' => $company->id, 'project_id' => $project->id, 'delivery_id' => $received->id, 'number' => 'RT-'.$company->code.'-2026-0001',
                    'period_key' => '2026', 'sequence' => 1, 'return_date' => '2026-06-03', 'reason' => 'damaged', 'status' => 'posted',
                    'client_uuid' => (string) Str::uuid(),
                ]);
                $return->save();
                $records['{return}'] = $return->id;

                // S11: a final invoice (its routes answer with validation errors for a second call, never a 404) and its payment.
                $invoice = (new Invoice)->forceFill([
                    'company_id' => $company->id, 'project_id' => $project->id, 'kind' => 'full', 'layout' => 'invoice', 'status' => 'draft', 'tax_mode' => 'none',
                    'subtotal' => 1000, 'ppn' => 0, 'total' => 1000, 'client_uuid' => (string) Str::uuid(),
                ]);
                $invoice->save();
                $invoice->forceFill(['status' => 'final'])->save();
                $payment = (new Payment)->forceFill([
                    'company_id' => $company->id, 'project_id' => $project->id, 'invoice_id' => $invoice->id, 'received_date' => '2026-06-01',
                    'cash_amount' => 100, 'method' => 'tunai', 'status' => 'active', 'client_uuid' => (string) Str::uuid(),
                ]);
                $payment->save();
                $records['{invoice}'] = $invoice->id;
                $records['{payment}'] = $payment->id;

                // S17: a supplier payment on the purchase and an other cost of the project.
                $supplierPayment = (new PurchasePayment)->forceFill([
                    'company_id' => $company->id, 'purchase_id' => $purchase->id, 'paid_date' => '2026-06-01', 'amount' => 100,
                    'method' => 'tunai', 'status' => 'active', 'client_uuid' => (string) Str::uuid(),
                ]);
                $supplierPayment->save();
                $records['{supplierPayment}'] = $supplierPayment->id;
                $cost = (new ProjectCostEntry)->forceFill([
                    'company_id' => $company->id, 'project_id' => $project->id, 'cost_date' => '2026-06-01', 'category' => 'lainnya',
                    'description' => 'Biaya contoh', 'amount' => 100, 'client_uuid' => (string) Str::uuid(),
                ]);
                $cost->save();
                $records['{cost}'] = $cost->id;

                // S-77: an opening receivable and a collection on it.
                $opening = (new OpeningReceivable)->forceFill([
                    'company_id' => $company->id, 'client_id' => $client->id, 'number' => 'PA-'.$company->code.'-2026-9001', 'effective_date' => '2026-01-31',
                    'amount' => 1000, 'status' => 'active', 'client_uuid' => (string) Str::uuid(),
                ]);
                $opening->save();
                $collection = (new OpeningReceivableCollection)->forceFill([
                    'company_id' => $company->id, 'opening_receivable_id' => $opening->id, 'received_date' => '2026-06-01', 'cash_amount' => 100,
                    'deduction_amount' => 0, 'method' => 'tunai', 'status' => 'active', 'client_uuid' => (string) Str::uuid(),
                ]);
                $collection->save();
                $records['{openingReceivable}'] = $opening->id;
                $records['{openingCollection}'] = $collection->id;
            }

            return $records;
        })();
    }

    /**
     * S18: the import preview of one user for the S-54 apply route. It has no rows, so the apply answers with its refusal
     * (a redirect), and a token of anybody else is a 404 (the preview belongs to the user who made it).
     *
     * @return array<string, string>
     */
    public static function importPreview(User $user): array
    {
        $created = now();
        $preview = ImportPreview::query()->create([
            'token' => (string) Str::uuid(), 'user_id' => $user->id, 'kind' => 'clients', 'file_sha256' => str_repeat('a', 64),
            'rows' => [], 'summary' => ['created' => 0, 'updated' => 0, 'errors' => 0],
            'created_at' => $created, 'expires_at' => $created->copy()->addMinutes(ImportPreview::MINUTES),
        ]);

        return ['{token}' => $preview->token];
    }

    public static function count(Company $company, ?int $id = null): StockRecord
    {
        $count = (new StockRecord)->forceFill(array_filter([
            'id' => $id, 'company_id' => $company->id, 'type' => 'count', 'status' => 'draft', 'record_date' => '2026-06-01',
            'scope' => 'all', 'client_uuid' => (string) Str::uuid(),
        ], fn ($v) => $v !== null));
        $count->save();

        return $count;
    }

    public static function attachment(Company $company, Project $project, ?int $id = null): Attachment
    {
        $path = "projects/{$project->id}/files/matrix-".Str::lower((string) Str::ulid()).'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF\n");

        $attachment = (new Attachment)->forceFill(array_filter([
            'id' => $id, 'company_id' => $company->id, 'project_id' => $project->id, 'kind' => 'lainnya', 'original_name' => 'contoh.pdf',
            'path' => $path, 'mime' => 'application/pdf', 'size_bytes' => 14, 'sha256' => str_repeat('a', 64),
        ], fn ($v) => $v !== null));
        $attachment->save();

        return $attachment;
    }
}

<?php

namespace App\Http\Controllers;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Deliveries\DeliveryWriter;
use App\Domain\Documents\FinalizeDocument;
use App\Enums\Capability;
use App\Enums\ProjectStatus;
use App\Exceptions\InsufficientStock;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\ProjectNavigation;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-33 *Surat Jalan* form and its actions: create (A-DLV-01), save the draft (A-DLV-02) and delete it (A-DLV-03). The
 * work is done by {@see DeliveryWriter} under the project lock; *Simpan & finalkan* then finalizes the Surat Jalan
 * through the document engine (A-DOC-06), which issues the *Dari stok* lines. When that step is refused (stock,
 * missing data) the draft stays saved and the user lands on its form with the reason.
 */
class DeliveryController extends Controller
{
    public function create(Request $request, Project $project): Response|RedirectResponse
    {
        if ($project->status !== ProjectStatus::Active) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('deliveries.project_not_running')]);

            return redirect()->route('projects.deliveries', $project, 303);
        }

        return $this->form($request, $project, null);
    }

    public function edit(Request $request, Delivery $delivery): Response|RedirectResponse
    {
        $project = Project::query()->findOrFail($delivery->project_id);
        if ($delivery->kind !== 'goods' || $delivery->status !== 'draft') {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('deliveries.not_draft')]);

            return redirect()->route('projects.deliveries', $project, 303);
        }

        return $this->form($request, $project, $delivery);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $this->validated($request, null);
        $user = $request->user();
        $this->guardFinalize($request);

        [$delivery] = DeliveryWriter::create($project, [...$data, 'client_uuid' => (string) $request->input('client_uuid')], $user);

        return $this->after($request, $delivery, 'A-DLV-01');
    }

    public function update(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $this->validated($request, $delivery);
        $this->guardFinalize($request);

        $saved = DeliveryWriter::update($delivery, [...$data, 'version' => (int) $request->input('version')], $request->user());
        $this->flashSaved($request, $saved);

        return $this->after($request, $saved, 'A-DLV-02');
    }

    public function destroy(Request $request, Delivery $delivery): RedirectResponse
    {
        $project = Project::query()->findOrFail($delivery->project_id);
        DeliveryWriter::destroy($delivery, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-03', 'success')]);

        return redirect()->route('projects.deliveries', $project, 303);
    }

    /** The saved result: a plain save goes back to the stage; *Simpan & finalkan* finalizes the Surat Jalan. */
    private function after(Request $request, Delivery $delivery, string $action): RedirectResponse
    {
        if (! $request->boolean('finalize')) {
            if ($action === 'A-DLV-01') {
                Inertia::flash('toast', ['type' => 'success', 'message' => __('deliveries.draft_saved')]);
            }

            return redirect()->route($action === 'A-DLV-01' ? 'projects.deliveries' : 'deliveries.edit', $action === 'A-DLV-01' ? $delivery->project_id : $delivery, 303);
        }

        $document = $delivery->document();
        $edit = route('deliveries.edit', $delivery, false);
        if ($document === null || $delivery->status !== 'draft') {
            return redirect()->route('projects.deliveries', $delivery->project_id, 303);
        }
        try {
            $final = app(FinalizeDocument::class)->run($document, $document->version, (string) $request->input('finalize_uuid'), $request->user());
        } catch (InsufficientStock $e) {
            // The form shows the shortages itself, with their fixes (*Ubah ke Langsung dari pemasok*, *Catat penerimaan*), so
            // the same sentence is not repeated in a toast (S14 copy review).
            Inertia::flash('shortages', $e->shortages);

            return redirect()->to($edit, 303);
        } catch (ValidationException $e) {
            throw $e->redirectTo($edit);
        }
        $download = route('documents.download', $final, false);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Copy::action('A-DLV-01', 'success', ['nomor' => $final->printedNumber()]),
            'link' => ['label' => 'Unduh', 'href' => $download],
        ]);

        return redirect()->route('projects.deliveries', $delivery->project_id, 303);
    }

    /** A save of the form keeps the user on it with the new version. */
    private function flashSaved(Request $request, Delivery $delivery): void
    {
        if (! $request->boolean('finalize')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DLV-02', 'success')]);
        }
    }

    private function guardFinalize(Request $request): void
    {
        if ($request->boolean('finalize')) {
            abort_unless($request->user()->hasCapability(Capability::DocumentsFinalize), 403);
            $request->validate(['finalize_uuid' => ['required', 'uuid']]);
        }
    }

    /**
     * @return array{send_date: string, address: ?string, recipient_name: ?string, notes: ?string, lines: list<array{project_item_id: int, quantity: string, source: string, serial_numbers: ?string}>}
     */
    private function validated(Request $request, ?Delivery $delivery): array
    {
        $rules = [
            'send_date' => ['required', 'date_format:Y-m-d'],
            'address' => ['nullable', 'string', 'max:1000'],
            'recipient_name' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.project_item_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'lines.*.source' => ['required', Rule::in(['stock', 'direct'])],
            'lines.*.serial_numbers' => ['nullable', 'string', 'max:1000'],
        ];
        $rules += $delivery === null ? ['client_uuid' => ['required', 'uuid']] : ['version' => ['required', 'integer']];
        $data = $request->validate($rules, [
            'lines.required' => __('deliveries.no_lines'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
            'lines.*.project_item_id.distinct' => __('deliveries.duplicate_line'),
        ]);
        if (BusinessDate::isFuture($data['send_date'])) {
            throw ValidationException::withMessages(['send_date' => __('deliveries.future_date')]);
        }
        // The form lists every item; those left at 0 are not part of this delivery.
        $lines = [];
        foreach ($data['lines'] as $line) {
            if (! BigDecimal::of($line['quantity'])->isZero()) {
                $lines[] = [
                    'project_item_id' => (int) $line['project_item_id'],
                    'quantity' => $line['quantity'],
                    'source' => $line['source'],
                    'serial_numbers' => $line['serial_numbers'] ?? null,
                ];
            }
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('deliveries.no_lines')]);
        }

        return [
            'send_date' => $data['send_date'],
            'address' => self::text($data['address'] ?? null),
            'recipient_name' => self::text($data['recipient_name'] ?? null),
            'notes' => self::text($data['notes'] ?? null),
            'lines' => $lines,
        ];
    }

    private function form(Request $request, Project $project, ?Delivery $delivery): Response
    {
        $user = $request->user();
        $project->load(['company:id,code,legal_name', 'client:id,name,address,city', 'unit:id,name,address,city', 'contact:id,name,position', 'client.contacts:id,client_id,name,position']);
        $items = ProjectItem::query()->where('project_id', $project->id)->where('kind', 'goods')
            ->with(['product:id,code,track_stock,is_active,photo_sha256', 'product.barcodes:id,product_id,barcode'])->orderBy('position')->orderBy('id')->get();
        $remaining = DeliveryProgress::remaining($items, $delivery?->id);
        $stock = DB::table('stock_balances')->where('company_id', $project->company_id)
            ->whereIn('product_id', $items->pluck('product_id')->filter()->all())->pluck('quantity', 'product_id');
        $lines = $delivery?->lines->keyBy('project_item_id');
        $anyRemaining = $items->contains(fn (ProjectItem $i) => BigDecimal::of($remaining[$i->id])->isPositive());
        $facts = $project->facts ?? [];

        $addresses = array_values(array_unique(array_filter([
            // F-01 (work or delivery location) is a project fact; S10's *Data untuk dokumen* form fills it.
            is_array($facts) && is_string($facts['location'] ?? $facts['f01'] ?? null) ? trim((string) ($facts['location'] ?? $facts['f01'])) : null,
            self::address($project->unit?->name, $project->unit?->address, $project->unit?->city),
            self::address($project->client->name, $project->client->address, $project->client->city),
        ])));
        $recipients = array_values(array_unique(array_filter([
            $project->contact?->name,
            ...$project->client->contacts->pluck('name')->all(),
        ])));

        ProjectNavigation::activate($request, $project);

        return Inertia::render('deliveries/form', [
            'project' => [
                'id' => $project->id,
                'number' => $project->number,
                'title' => $project->title,
                'company' => $project->company->only(['id', 'code', 'legal_name']),
                'back_href' => route('projects.deliveries', $project, false),
            ],
            'delivery' => $delivery ? [
                'id' => $delivery->id,
                'version' => $delivery->version,
                'send_date' => $delivery->send_date->toDateString(),
                'address' => $delivery->address,
                'recipient_name' => $delivery->recipient_name,
                'notes' => $delivery->notes,
                'document_id' => $delivery->document()?->id,
                'updated_by_name' => $delivery->editor?->name,
            ] : null,
            'items' => $items->filter(fn (ProjectItem $i) => BigDecimal::of($remaining[$i->id])->isPositive() || $lines?->has($i->id))
                ->map(function (ProjectItem $i) use ($remaining, $stock, $lines) {
                    $tracked = (bool) $i->product?->track_stock;
                    $line = $lines?->get($i->id);

                    return [
                        'id' => $i->id,
                        'name' => $i->name,
                        'specification' => $i->specification,
                        'unit' => $i->unit,
                        'ordered' => (string) $i->quantity,
                        'remaining' => $remaining[$i->id],
                        'tracked' => $tracked,
                        'stock' => $tracked ? (string) BigDecimal::of((string) ($stock[$i->product_id] ?? '0'))->toScale(3) : null,
                        'product_id' => $i->product_id,
                        'product_code' => $i->product?->code,
                        'photo_url' => $i->product?->photoUrl('thumb'),
                        'barcodes' => $i->product ? $i->product->barcodes->pluck('barcode')->values()->all() : [],
                        'line' => $line ? [
                            'quantity' => (string) $line->quantity,
                            'source' => $line->source,
                            'serial_numbers' => $line->serial_numbers,
                        ] : null,
                    ];
                })->values()->all(),
            // Fully delivered goods, only so a scan of one says *Melebihi sisa* (IS-08) rather than *tidak ada di proyek ini* (IS-12).
            'delivered' => $items->filter(fn (ProjectItem $i) => ! BigDecimal::of($remaining[$i->id])->isPositive() && ! $lines?->has($i->id) && $i->product !== null)
                ->map(fn (ProjectItem $i) => [
                    'name' => $i->name,
                    'unit' => $i->unit,
                    'product_code' => $i->product->code,
                    'barcodes' => $i->product->barcodes->pluck('barcode')->values()->all(),
                ])->values()->all(),
            'suggestions' => ['addresses' => $addresses, 'recipients' => $recipients],
            'today' => BusinessDate::today(),
            'canFinalize' => $user->hasCapability(Capability::DocumentsFinalize),
            'availability' => [
                'A-DLV-01' => $delivery ? Availability::enabled() : Availability::for('A-DLV-01', true, $anyRemaining),
                'A-DLV-03' => $delivery ? Availability::enabled() : Availability::hidden(),
            ],
            'sjDocument' => $delivery && ($doc = $delivery->document()) instanceof Document ? [
                'id' => $doc->id,
                'preview_url' => route('documents.show', $doc, false),
            ] : null,
        ]);
    }

    private static function address(?string $name, ?string $address, ?string $city): ?string
    {
        $text = implode(', ', array_filter([$name !== null ? trim($name) : null, $address !== null ? trim($address) : null, $city !== null ? trim($city) : null]));

        return $text === '' ? null : $text;
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}

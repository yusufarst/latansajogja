<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Issuing;
use App\Enums\ProjectStatus;
use App\Exceptions\IdempotencyMismatch;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockRecord;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-46 *Keluarkan barang* (A-STK-03; BR-105): a manual issue with a reason, scanned or searched, at the moving-average
 * value. The company's tracked goods and their available quantities are preloaded for the scan lookup (IS-07); the
 * server decides the availability again under the balance locks.
 */
class IssueController extends Controller
{
    /** The most products preloaded for the scan lookup; a code outside them is still found by the server lookup. */
    private const PRELOAD = 5000;

    public function create(Request $request): Response
    {
        $user = $request->user();
        $companies = Company::query()->whereIn('id', $user->companyIds())->where('is_active', true)->orderBy('code')
            ->get(['id', 'code', 'legal_name', 'stock_negative_allowed']);
        $companyIds = $companies->pluck('id')->all();

        $preset = null;
        if ($request->query('project') !== null) {
            $preset = Project::query()->visibleTo($user)->whereKey((int) $request->query('project'))->first();
            abort_if($preset === null, 404);
            if ($preset->status !== ProjectStatus::Active || ! $companies->contains('id', $preset->company_id)) {
                $preset = null;
            }
        }
        $companyId = $preset?->company_id ?? BalanceController::companyFilter($request);
        if (! $companies->contains('id', $companyId)) {
            $companyId = (int) ($companies->first()->id ?? 0);
        }

        $products = Product::query()->active()->where('kind', 'goods')->where('track_stock', true)->with('barcodes:id,product_id,barcode')
            ->orderByRaw('lower(name)')->orderBy('id')->limit(self::PRELOAD)->get();
        $available = [];
        foreach (DB::table('stock_balances')->whereIn('company_id', $companyIds)->whereIn('product_id', $products->pluck('id'))
            ->get(['company_id', 'product_id', 'quantity']) as $row) {
            $available[(int) $row->product_id][(int) $row->company_id] = (string) $row->quantity;
        }

        return Inertia::render('stock/issues/create', [
            'companies' => $companies,
            'company' => $companyId ?: null,
            'projects' => Project::query()->visibleTo($user)->where('status', ProjectStatus::Active->value)->whereIn('company_id', $companyIds)
                ->orderByDesc('number')->limit(300)->get(['id', 'company_id', 'number', 'title'])
                ->map(fn (Project $p) => ['id' => $p->id, 'company_id' => $p->company_id, 'number' => $p->number, 'title' => $p->title])->values(),
            'project' => $preset?->id,
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'unit' => $p->unit,
                'photo_url' => $p->photoUrl('thumb'),
                'barcodes' => $p->barcodes->pluck('barcode')->values(),
                'available' => (object) ($available[$p->id] ?? []),
            ])->values(),
            'reasons' => StockRecord::REASON_LABELS,
            'today' => BusinessDate::today(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
            'reason' => ['required', Rule::in(array_keys(StockRecord::REASON_LABELS))],
            'project_id' => ['nullable', 'required_if:reason,project', 'prohibited_unless:reason,project', 'integer'],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:500'],
            'record_date' => ['required', 'date_format:Y-m-d'],
            'client_uuid' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
        ], [
            'lines.required' => Copy::action('A-STK-03', 'disabled_reason'),
            'lines.min' => Copy::action('A-STK-03', 'disabled_reason'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
            'lines.*.product_id.distinct' => __('stock.duplicate_line'),
            'reason.required' => __('stock.issue_reason_required'),
            'reason.in' => __('stock.issue_reason_required'),
            'project_id.required_if' => __('stock.issue_project_required'),
            'note.required_if' => __('stock.issue_note_required'),
        ]);
        if (BusinessDate::isFuture($data['record_date'])) {
            throw ValidationException::withMessages(['record_date' => __('stock.future_date_issue')]);
        }
        $note = isset($data['note']) ? trim($data['note']) : '';
        $errors = [];
        if ($data['reason'] === 'other' && $note === '') {
            $errors['note'] = __('stock.issue_note_required');
        }
        foreach ($data['lines'] as $i => $line) {
            if (BigDecimal::of($line['quantity'])->isZero()) {
                $errors["lines.{$i}.quantity"] = __('projects.quantity_format');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        if ($data['reason'] === 'project'
            && ! Project::query()->visibleTo($user)->whereKey((int) $data['project_id'])->where('company_id', (int) $data['company_id'])->exists()) {
            throw ValidationException::withMessages(['project_id' => __('stock.issue_project_missing')]);
        }

        $payload = [
            'company_id' => (int) $data['company_id'],
            'reason' => $data['reason'],
            'project_id' => $data['reason'] === 'project' ? (int) $data['project_id'] : null,
            'note' => $note === '' ? null : $note,
            'record_date' => $data['record_date'],
            'client_uuid' => $data['client_uuid'],
            'lines' => array_map(fn (array $l) => ['product_id' => (int) $l['product_id'], 'quantity' => $l['quantity']], array_values($data['lines'])),
        ];

        $existing = fn () => StockRecord::query()->where('client_uuid', $payload['client_uuid'])->first();
        $record = $existing();
        if ($record === null) {
            try {
                $record = Tx::run(fn () => Issuing::store($payload, $user));
            } catch (UniqueConstraintViolationException $e) {
                $record = $existing() ?? throw $e;
            }
        }
        if (! self::sameRequest($record, $payload)) {
            throw new IdempotencyMismatch;
        }

        Inertia::flash('issueResult', [
            'record' => ['id' => $record->id, 'number' => $record->number],
            'message' => Copy::fill(__('stock.issue_saved'), ['nomor' => $record->number]),
        ]);

        return redirect()->route('stock.issues.create', ['company' => $record->company_id], 303);
    }

    /**
     * The same `client_uuid` with another company, reason, project or lines is a different request (409).
     *
     * @param  array<string, mixed>  $payload
     */
    private static function sameRequest(StockRecord $record, array $payload): bool
    {
        if ($record->type !== 'issue' || $record->company_id !== $payload['company_id'] || $record->reason !== $payload['reason']
            || $record->project_id !== $payload['project_id']) {
            return false;
        }
        $saved = $record->lines()->get(['product_id', 'quantity'])
            ->mapWithKeys(fn ($l) => [(int) $l->product_id => (string) BigDecimal::of((string) $l->quantity)->toScale(3)])->sortKeys()->all();
        $sent = collect($payload['lines'])
            ->mapWithKeys(fn ($l) => [(int) $l['product_id'] => (string) BigDecimal::of($l['quantity'])->toScale(3)])->sortKeys()->all();

        return $saved === $sent;
    }
}

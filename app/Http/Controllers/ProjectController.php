<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Numbering\RecordNumber;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectRegister;
use App\Domain\Projects\ProjectStateBuilder;
use App\Domain\Projects\ProjectTotals;
use App\Domain\Projects\StepTargets;
use App\Enums\Capability;
use App\Enums\ProjectStatus;
use App\Enums\TaxMode;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\StaleVersion;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Copy;
use App\Support\Listing;
use App\Support\Tx;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S-20 *Semua proyek* (A-PRJ-14), S-21 *Proyek baru* (A-PRJ-01) and *Ubah data proyek* (A-PRJ-03). */
class ProjectController extends Controller
{
    /** List status filter → stored statuses; the six phase tabs are independent of this optional stored status filter. */
    public const STATUS_FILTERS = [
        'aktif' => ['quotation', 'active'],
        'penawaran' => ['quotation'],
        'berjalan' => ['active'],
        'selesai' => ['completed', 'completed_with_note'],
        'batal' => ['cancelled'],
        'semua' => [],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $status = array_key_exists((string) $request->query('status'), self::STATUS_FILTERS) ? (string) $request->query('status') : 'semua';
        $window = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', ...($request->filled('dari') ? ['after_or_equal:dari'] : [])],
        ]);
        $phase = array_key_exists((string) $request->query('phase'), ProjectRegister::PHASES) ? (string) $request->query('phase') : 'semua';
        $sort = in_array($request->query('sort'), ['title', 'amount'], true) ? (string) $request->query('sort') : 'new';
        $companyId = CompanyFilter::effective($request);
        $clientId = (int) $request->query('client', 0);

        $query = Project::query()->visibleTo($user)->with(['company:id,code,legal_name', 'client:id,name']);
        if (self::STATUS_FILTERS[$status] !== []) {
            $query->whereIn('status', self::STATUS_FILTERS[$status]);
        }
        if ($companyId > 0) {
            $query->where('company_id', $companyId);
        }
        if ($clientId > 0) {
            $query->where('client_id', $clientId);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w->whereRaw('lower(title) like ?', [$like])
                ->orWhereRaw('lower(number) like ?', [$like])
                ->orWhereHas('client', fn (Builder $c) => $c->whereRaw('lower(name) like ?', [$like])));
        }
        if (! empty($window['dari'])) {
            $query->where('updated_at', '>=', CarbonImmutable::parse($window['dari'], 'Asia/Jakarta')->utc());
        }
        if (! empty($window['sampai'])) {
            $query->where('updated_at', '<', CarbonImmutable::parse($window['sampai'], 'Asia/Jakarta')->addDay()->utc());
        }
        $counts = ProjectRegister::group($query, $phase, $sort);

        $page = Listing::page($query, $request, fn (Project $p) => $p);
        $projects = $page['data'];
        $states = ProjectStateBuilder::build($projects);
        $totals = ProjectTotals::many($projects);
        $progress = ProjectRegister::progress($projects, $user);

        return Inertia::render('projects/index', [
            'projects' => [
                'data' => array_map(fn (Project $p) => [
                    'id' => $p->id,
                    'number' => $p->number,
                    'title' => $p->title,
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'company' => ['id' => $p->company->id, 'code' => $p->company->code, 'legal_name' => $p->company->legal_name],
                    'client' => ['id' => $p->client->id, 'name' => $p->client->name],
                    'value' => $totals[$p->id]->total,
                    'phase' => $p->project_phase,
                    'updated_at' => $p->updated_at?->toISOString(),
                    'progress' => $progress[$p->id],
                    'next_step' => NextStep::evaluate($states[$p->id])->text,
                    'next_action' => StepTargets::present(NextStep::evaluate($states[$p->id]), $p, $user)['button'],
                ], $projects),
                'meta' => $page['meta'],
            ],
            'phases' => ProjectRegister::PHASES,
            'phaseCounts' => $counts,
            'filters' => ['phase' => $phase, 'sort' => $sort, 'dari' => $window['dari'] ?? '', 'sampai' => $window['sampai'] ?? '', 'q' => $q, 'status' => $status, 'company' => CompanyFilter::explicit($request) ?: null, 'client' => $clientId ?: null],
            'filterClient' => $clientId > 0 ? Client::query()->whereKey($clientId)->first(['id', 'name']) : null,
            'statuses' => ['aktif' => 'Penawaran dan berjalan', 'penawaran' => 'Penawaran', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Batal', 'semua' => 'Semua status'],
            'canManage' => $user->hasCapability(Capability::ProjectsManage),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = self::validateProject($request, creating: true);
        $data += $request->validate(ProjectItemsController::rowRules(creating: true), [
            'items.*.quantity.regex' => __('projects.quantity_format'),
            'items.max' => __('projects.too_many_rows'),
        ]);
        $user = $request->user();

        // A-PRJ-01 always starts with the company default. A tax choice belongs
        // only to the validated price grid (A-PRJ-04, same projects.manage grant).
        if (! empty($data['items'])) {
            $data += $request->validate(['tax_mode' => ['sometimes', Rule::enum(TaxMode::class)]]);
        }

        $project = self::createOnce($data, $user, function (Company $company) use ($data, $user): Project {
            $project = self::newProject($company, $data, $user);
            Activity::log('A-PRJ-01', $project, ['number' => [null, $project->number]], companyId: $company->id, projectId: $project->id, userId: $user->id);

            if (! empty($data['items'])) {
                $project->refresh();
                ProjectItemsController::write($project, $user, [
                    'version' => $project->version,
                    'tax_mode' => $project->tax_mode === TaxMode::None
                        ? TaxMode::None->value
                        : ($data['tax_mode'] ?? $project->tax_mode->value),
                    'items' => $data['items'],
                ]);
            }

            return $project;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-01', 'success', ['nomor' => $project->number])]);

        return redirect()->route(empty($data['items']) ? 'projects.items' : 'projects.documents', $project, 303);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        if ($project->status->isClosed()) {
            throw ValidationException::withMessages(['title' => __('projects.closed')]);
        }
        $data = self::validateProject($request, creating: false, project: $project);
        $user = $request->user();

        Tx::run(function () use ($project, $data, $user): void {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, $locked->editor?->name);
            if ($locked->status->isClosed()) {
                throw ValidationException::withMessages(['title' => __('projects.closed')]);
            }
            $companyId = (int) $data['company_id'];
            if ($companyId !== $locked->company_id && self::companyLocked($locked)) {
                throw ValidationException::withMessages(['company_id' => Copy::action('A-PRJ-03', 'disabled_reason')]);
            }
            // JOGJA-GAP-014 (BR-10, J-03): a final document names the client and unit, so both are fixed with the
            // company; the contact (PIC) may still change.
            $unitId = isset($data['client_unit_id']) ? (int) $data['client_unit_id'] : null;
            $moved = array_filter([
                'client_id' => (int) $data['client_id'] !== $locked->client_id,
                'client_unit_id' => $unitId !== $locked->client_unit_id,
            ]);
            if ($moved !== [] && self::clientLocked($locked)) {
                throw ValidationException::withMessages(array_map(fn () => __('projects.client_locked'), $moved));
            }
            // BR-76: an opening receivable names the client and company of the project it points at, so neither moves.
            if (isset($moved['client_id']) && self::openingReceivableLinked($locked)) {
                throw ValidationException::withMessages(['client_id' => __('projects.client_locked_opening')]);
            }

            $locked->fill([
                'client_id' => $data['client_id'],
                'client_unit_id' => $data['client_unit_id'] ?? null,
                'client_contact_id' => $data['client_contact_id'] ?? null,
                'title' => trim($data['title']),
                'channel' => $data['channel'],
            ]);
            if ($companyId !== $locked->company_id) {
                // The number starts with the company code (S-20 relies on it), so a move draws one from the new company.
                $target = Company::query()->whereKey($companyId)->firstOrFail();
                $locked->company_id = $companyId;
                $locked->number = RecordNumber::project($target, (int) substr(BusinessDate::today(), 0, 4));
            }
            $changes = Activity::diff($locked, ['company_id', 'number', 'client_id', 'client_unit_id', 'client_contact_id', 'title', 'channel']);
            if ($changes === []) {
                return;
            }
            $locked->save();
            if (isset($changes['company_id'])) {
                // The cascading key moved the drafts along; their signatory must belong to the new issuing company.
                Document::query()->where('project_id', $locked->id)->where('status', 'draft')->get()
                    ->each(fn (Document $d) => $d->forceFill(['signatory_id' => DocumentDrafts::defaultSignatory($companyId, $d->type)])->save());
                // S11: draft invoices move with the project; the bank account they show must be the new company's (the
                // key pairs an account with its company and is checked at commit).
                Invoice::query()->where('project_id', $locked->id)->where('status', 'draft')->update([
                    'bank_account_id' => CompanyBankAccount::query()->where('company_id', $companyId)->where('is_active', true)
                        ->orderByDesc('is_default')->orderBy('id')->value('id'),
                ]);
            }
            Activity::log('A-PRJ-03', $locked, $changes, companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-03', 'success')]);

        return back(303);
    }

    /**
     * BR-10: the company is fixed once any document of the project is final (or revised or void) and, JOGJA-DEF-009,
     * once a fact of that company points at the project: a delivery past Draf, a return, a purchase past Draf, a posted
     * or cancelled stock record, any stock movement, a payment or an opening receivable (JOGJA-GAP-010). Those rows are frozen or keep the company of their numbers, so
     * moving them would fail; the project is duplicated to the other company instead.
     */
    public static function companyLocked(Project $project): bool
    {
        $id = $project->id;

        return DB::table('documents')->where('project_id', $id)->where('status', '<>', 'draft')->exists()
            || DB::table('deliveries')->where('project_id', $id)->where('status', '<>', 'draft')->exists()
            || DB::table('delivery_returns')->where('project_id', $id)->exists()
            || DB::table('purchases')->where('project_id', $id)->where('status', '<>', 'draft')->exists()
            || DB::table('stock_records')->where('project_id', $id)->where('status', '<>', 'draft')->exists()
            || DB::table('stock_movements')->where('project_id', $id)->exists()
            || DB::table('payments')->where('project_id', $id)->exists()
            || self::openingReceivableLinked($project);
    }

    /** JOGJA-GAP-010 (BR-76): an opening receivable (even a voided one keeps its number) points at the project, with its company and client. */
    public static function openingReceivableLinked(Project $project): bool
    {
        return DB::table('opening_receivables')->where('project_id', $project->id)->exists();
    }

    /**
     * BR-10, JOGJA-GAP-014 and decision J-03: the first final invoice (or Nota, also once revised or void, because its
     * number was issued to that client) fixes the client and unit; a final Penawaran, Surat Jalan or BAST does not. Every
     * Kuitansi, Lampiran and SPP is built from such an invoice, so it is covered too. The company lock above stays wider.
     */
    public static function clientLocked(Project $project): bool
    {
        return DB::table('invoices')->where('project_id', $project->id)->where('status', '<>', 'draft')->exists();
    }

    /**
     * The project fields shared by A-PRJ-01, A-PRJ-02 and A-PRJ-03, checked against the user's scope and the
     * client's own units and contacts.
     *
     * @return array<string, mixed>
     */
    public static function validateProject(Request $request, bool $creating, ?Project $project = null): array
    {
        $user = $request->user();
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'client_unit_id' => ['nullable', 'integer'],
            'client_contact_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:200', 'not_regex:/^\s*$/'],
            'channel' => ['required', Rule::in(array_keys(Project::CHANNELS))],
            ...($creating ? ['client_uuid' => ['required', 'uuid']] : ['version' => ['required', 'integer']]),
        ]);

        $company = Company::query()->findOrFail((int) $data['company_id']);
        $companyChanged = $project === null || $project->company_id !== $company->id;
        if (! $company->is_active && $companyChanged) {
            throw ValidationException::withMessages(['company_id' => __('projects.company_inactive')]);
        }
        $client = Client::query()->findOrFail((int) $data['client_id']);
        $clientChanged = $project === null || $project->client_id !== $client->id;
        if (! $client->is_active && $clientChanged) {
            throw ValidationException::withMessages(['client_id' => __('projects.client_inactive')]);
        }
        if (! empty($data['client_unit_id'])) {
            $ok = ClientUnit::query()->whereKey($data['client_unit_id'])->where('client_id', $client->id)
                ->where(fn ($w) => $w->where('is_active', true)->when($project, fn ($k) => $k->orWhere('id', $project->client_unit_id)))->exists();
            if (! $ok) {
                throw ValidationException::withMessages(['client_unit_id' => __('projects.unit_mismatch')]);
            }
        }
        if (! empty($data['client_contact_id'])) {
            $ok = ClientContact::query()->whereKey($data['client_contact_id'])->where('client_id', $client->id)
                ->where(fn ($w) => $w->where('is_active', true)->when($project, fn ($k) => $k->orWhere('id', $project->client_contact_id)))->exists();
            if (! $ok) {
                throw ValidationException::withMessages(['client_contact_id' => __('projects.contact_mismatch')]);
            }
        }

        return $data;
    }

    /**
     * One project per client_uuid (docs/02 §9): the number is drawn and the row inserted in one transaction; when the
     * key already exists the transaction is rolled back, so the counter returns the value, and the first project is
     * returned, or 409 `IDEMPOTENCY_MISMATCH` when it was created from a different payload.
     *
     * @param  array<string, mixed>  $data
     * @param  callable(Company): Project  $create
     */
    public static function createOnce(array $data, User $user, callable $create): Project
    {
        $existing = fn () => Project::query()->where('client_uuid', $data['client_uuid'])->first();
        $first = $existing();
        if ($first === null) {
            try {
                return Tx::run(function () use ($data, $create): Project {
                    $company = Company::query()->whereKey($data['company_id'])->lock('for share')->firstOrFail();
                    if (! $company->is_active) {
                        throw ValidationException::withMessages(['company_id' => __('projects.company_inactive')]);
                    }

                    return $create($company);
                });
            } catch (UniqueConstraintViolationException $e) {
                $first = $existing();
                if ($first === null) {
                    throw $e;
                }
            }
        }
        if (! in_array($first->company_id, $user->companyIds(), true)) {
            throw new IdempotencyMismatch;
        }
        foreach (['company_id', 'client_id', 'title'] as $key) {
            $sent = $key === 'title' ? trim((string) $data[$key]) : (int) $data[$key];
            if ($first->{$key} !== $sent) {
                throw new IdempotencyMismatch;
            }
        }

        return $first;
    }

    /** @param  array<string, mixed>  $data */
    public static function newProject(Company $company, array $data, User $user): Project
    {
        $project = new Project([
            'client_id' => $data['client_id'],
            'client_unit_id' => $data['client_unit_id'] ?? null,
            'client_contact_id' => $data['client_contact_id'] ?? null,
            'title' => trim((string) $data['title']),
            'channel' => $data['channel'],
            'status' => ProjectStatus::Quotation,
            // BR-21: only the effective, scoped company setting can enable PPN.
            'tax_mode' => $company->taxOn(BusinessDate::today())->isPkp ? TaxMode::Exclusive : TaxMode::None,
            'facts' => $data['facts'] ?? [],
        ]);
        $project->company_id = $company->id;
        $project->number = RecordNumber::project($company, (int) substr(BusinessDate::today(), 0, 4));
        $project->client_uuid = $data['client_uuid'];
        $project->created_by = $user->id;
        $project->updated_by = $user->id;
        $project->save();

        return $project;
    }
}

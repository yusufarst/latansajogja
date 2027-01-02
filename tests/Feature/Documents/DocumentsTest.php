<?php

use App\Domain\Documents\DocumentRenderer;
use App\Domain\Documents\DompdfRenderer;
use App\Domain\Documents\RenderedPdf;
use App\Domain\Documents\RenderFailed;
use App\Domain\Numbering\NumberingGuard;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\ActivityPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DOC-01 drafts, T-DOC-02 preview and drift, T-DOC-03 finalize (single), T-DOC-04 download, T-DOC-05 revise and
 * void, T-NUM-01 numbering, T-SEC-04 frozen finals — for the Penawaran (S6).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = readyCompany('C001');
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

function readyCompany(string $code): Company
{
    $company = Company::factory()->create([
        'code' => $code, 'legal_name' => "CV Contoh {$code}", 'legal_form' => 'CV', 'address' => 'Jl. Contoh No. 1',
        'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test',
    ]);
    $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
    $signatory->company_id = $company->id;
    $signatory->save();

    return $company;
}

function readyProject(?Company $company = null, array $items = [['Kertas A4', '10', 58000], ['Pulpen', '48', 4000]]): Project
{
    $client = Client::factory()->create(['name' => 'Dinas Contoh Kota', 'address' => 'Jl. Klien Contoh No. 2', 'city' => 'Yogyakarta']);

    return Project::factory()->for($company ?? test()->company)->for($client)->withItems($items)->create(['title' => 'Pengadaan ATK Contoh']);
}

function createPenawaran(Project $project, ?string $uuid = null): Document
{
    test()->post("/projects/{$project->id}/documents", ['type' => 'PNW', 'client_uuid' => $uuid ?? (string) Str::uuid()])
        ->assertSessionHasNoErrors();

    return Document::query()->where('project_id', $project->id)->where('type', 'PNW')->latest('id')->firstOrFail();
}

function finalizeDocument(Document $document, ?string $uuid = null): TestResponse
{
    return test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->fresh()->version, 'client_uuid' => $uuid ?? (string) Str::uuid()]);
}

function finalPenawaran(?Project $project = null): Document
{
    $document = createPenawaran($project ?? readyProject());
    finalizeDocument($document)->assertOk();

    return $document->fresh();
}

function pdfPlainText(string $bytes): string
{
    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

/** Runs a statement expected to fail inside a savepoint, so the test transaction stays usable. */
function rejected(Closure $statement): Closure
{
    return fn () => DB::transaction($statement);
}

/** A renderer that counts calls and can fail on final renders. */
function spyRenderer(bool $failFinal = false): object
{
    $spy = new class(app(DompdfRenderer::class), $failFinal) implements DocumentRenderer
    {
        public int $calls = 0;

        public function __construct(private DompdfRenderer $inner, private bool $failFinal) {}

        public function render(array $snapshot, bool $draft, array $images = []): RenderedPdf
        {
            $this->calls++;
            if ($this->failFinal && ! $draft) {
                throw new RenderFailed('Injected rendering failure.');
            }

            return $this->inner->render($snapshot, $draft, $images);
        }
    };
    app()->instance(DocumentRenderer::class, $spy);

    return $spy;
}

// ─── T-DOC-01 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('a Penawaran draft needs items; a second request opens the existing draft; a repeated client_uuid returns it', function () {
    $empty = Project::factory()->for($this->company)->create();
    $this->post("/projects/{$empty->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors(['type' => 'Barang dan harga belum ada. Isi barang dan harga terlebih dahulu.']);
    expect(Document::query()->count())->toBe(0);

    $project = readyProject();
    $uuid = (string) Str::uuid();
    $first = createPenawaran($project, $uuid);
    expect($first->status)->toBe('draft')->and($first->number)->toBeNull()
        ->and($first->document_date->toDateString())->toBe('2026-06-10')
        ->and($first->signatory_id)->toBe(CompanySignatory::query()->where('company_id', $this->company->id)->value('id'))
        ->and($first->fields['validity_date'])->toBe('2026-06-24');

    $this->post("/projects/{$project->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])
        ->assertRedirect("/documents/{$first->id}");
    $this->post("/projects/{$project->id}/documents", ['type' => 'PNW', 'client_uuid' => $uuid])->assertRedirect("/documents/{$first->id}");
    expect(Document::query()->count())->toBe(1);

    // The same key for another project is a mismatch, never a second draft.
    $this->postJson('/projects/'.readyProject()->id.'/documents', ['type' => 'PNW', 'client_uuid' => $uuid])->assertStatus(409);
    // Types whose source arrives later cannot be created yet.
    $this->post("/projects/{$project->id}/documents", ['type' => 'INV', 'client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('type');
})->group('T-DOC-01');

test('saving a draft validates the date, the signatory company and the validity; the version guards it', function () {
    $document = createPenawaran(readyProject());
    $other = readyCompany('C002');
    $foreign = CompanySignatory::query()->where('company_id', $other->id)->value('id');
    $payload = fn (array $o = []) => ['version' => $document->fresh()->version, 'document_date' => '2026-06-09',
        'signatory_id' => $document->signatory_id, 'validity_date' => '2026-06-30', 'notes' => 'Catatan contoh', ...$o];

    $this->patch("/documents/{$document->id}", $payload(['document_date' => '2026-06-11']))->assertSessionHasErrors('document_date');
    $this->patch("/documents/{$document->id}", $payload(['signatory_id' => $foreign]))->assertSessionHasErrors('signatory_id');
    $this->patch("/documents/{$document->id}", $payload(['validity_date' => '2026-06-01']))->assertSessionHasErrors('validity_date');

    $this->patch("/documents/{$document->id}", $payload())->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Tersimpan.');
    $document->refresh();
    expect($document->document_date->toDateString())->toBe('2026-06-09')->and($document->fields['notes'])->toBe('Catatan contoh')
        ->and($document->version)->toBe(2)
        ->and(ActivityLog::query()->where('action', 'A-DOC-05')->where('subject_id', $document->id)->exists())->toBeTrue();

    $this->patch("/documents/{$document->id}", [...$payload(), 'version' => 1, 'notes' => 'Lama'])
        ->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    expect($document->fresh()->fields['notes'])->toBe('Catatan contoh');
})->group('T-DOC-01');

test('Kelengkapan lists missing company and client data; deleting a draft removes only the draft', function () {
    $bare = Company::factory()->create(['code' => 'C009', 'legal_form' => null]);
    $project = Project::factory()->for($bare)->withItems([['Kertas', '1', 1000]])->create();
    $document = createPenawaran($project);

    $page = $this->get("/documents/{$document->id}")->assertOk()->viewData('page')['props'];
    expect($page['readiness']['ready'])->toBeFalse()
        ->and($page['readiness']['reason'])->toStartWith('Lengkapi ')
        ->and(collect($page['readiness']['checks'])->where('ok', false)->pluck('label')->all())
        ->toContain('Bentuk usaha perusahaan', 'Alamat perusahaan', 'Telepon perusahaan', 'E-mail perusahaan', 'Alamat klien', 'Penanda tangan')
        ->and($page['availability']['A-DOC-06'])->toBe(['visible' => true, 'enabled' => false, 'reason' => $page['readiness']['reason']]);
    finalizeDocument($document)->assertStatus(422)->assertJsonValidationErrors('document');

    $this->delete("/documents/{$document->id}")->assertRedirect("/projects/{$project->id}/order");
    expect(Document::query()->find($document->id))->toBeNull()->and($project->items()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'A-DOC-12')->exists())->toBeTrue();
})->group('T-DOC-01');

// ─── T-DOC-02 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('a draft preview is watermarked without a number, cached by its data and writes no business data', function () {
    $document = createPenawaran(readyProject());
    $spy = spyRenderer();
    $before = [$document->fresh()->version, ActivityLog::query()->count(), DB::table('document_issues')->count()];

    $response = $this->get("/documents/{$document->id}/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $text = pdfPlainText($response->getContent());
    expect($text)->toContain('DRAF')->toContain('diberikan saat difinalkan')->not->toContain('LJ/C001/PNW');

    $this->get("/documents/{$document->id}/preview")->assertOk();
    expect($spy->calls)->toBe(1)
        ->and([$document->fresh()->version, ActivityLog::query()->count(), DB::table('document_issues')->count()])->toBe($before);

    // Changed project data changes the snapshot, so the draft renders again (BR-30).
    ProjectItem::query()->where('project_id', $document->project_id)->first()->update(['unit_price' => 60000]);
    $this->get("/documents/{$document->id}/preview")->assertOk();
    expect($spy->calls)->toBe(2);
})->group('T-DOC-02');

test('a final preview streams the stored PDF; changed source data shows the drift until restored or revised', function () {
    $document = finalPenawaran();
    $stored = Storage::disk('local')->get($document->pdf_path);
    expect($this->get("/documents/{$document->id}/preview")->assertOk()->getContent())->toBe($stored);

    $props = fn () => $this->get("/documents/{$document->id}")->viewData('page')['props'];
    expect($props()['document']['drift'])->toBeFalse();

    $item = ProjectItem::query()->where('project_id', $document->project_id)->orderBy('id')->first();
    $item->update(['unit_price' => 59000]);
    expect($props()['document']['drift'])->toBeTrue()
        ->and($props()['document']['status'])->toBe('final');
    $item->update(['unit_price' => 58000]);
    expect($props()['document']['drift'])->toBeFalse();

    // After a revision is finalized from the new data, the current final no longer drifts.
    $item->update(['unit_price' => 59000]);
    $this->post("/documents/{$document->id}/revise", ['reason' => 'Harga kertas berubah dari pemasok.', 'client_uuid' => (string) Str::uuid()]);
    $revision = Document::query()->where('lineage_id', $document->lineage_id)->where('revision', 1)->sole();
    finalizeDocument($revision)->assertOk();
    $this->get("/documents/{$revision->id}")->assertInertia(fn ($page) => $page->where('document.drift', false));
})->group('T-DOC-02');

// ─── T-DOC-03 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('finalizing stores the number, snapshot hash, PDF hash, register entry and activity; a double submit returns the first result', function () {
    $document = createPenawaran(readyProject());
    $uuid = (string) Str::uuid();

    $response = finalizeDocument($document, $uuid)->assertOk();
    $final = $document->fresh();
    expect($final->status)->toBe('final')
        ->and($final->number)->toMatch('#^LJ/C001/PNW/2026/\d{6,}$#')
        ->and($response->json('number'))->toBe($final->number)
        ->and($response->json('message'))->toBe("Penawaran difinalkan — {$final->number}.")
        ->and($final->issue_year)->toBe(2026)
        ->and($final->snapshot_hash)->toHaveLength(64)
        ->and($final->snapshot['meta']['number'])->toBe($final->number)
        ->and($final->snapshot['totals']['total'])->toBe(772000)
        ->and($final->pdf_sha256)->toBe(hash('sha256', Storage::disk('local')->get($final->pdf_path)))
        ->and($final->pdf_path)->toBe("documents/{$final->company_id}/2026/{$final->sequence}-{$final->id}-{$final->pdf_sha256}.pdf")
        ->and($final->page_count)->toBeGreaterThanOrEqual(1)
        ->and(ActivityLog::query()->where('action', 'A-DOC-06')->where('subject_id', $final->id)->exists())->toBeTrue()
        ->and(DB::table('document_issues')->where('event', 'issued')->where('document_id', $final->id)->count())->toBe(1)
        ->and(NumberingGuard::read())->toBe($final->sequence);
    expect(pdfPlainText(Storage::disk('local')->get($final->pdf_path)))->toContain($final->number)->not->toContain('DRAF');

    // Double submit: same key, same result, nothing new.
    finalizeDocument($document, $uuid)->assertOk()->assertJsonPath('number', $final->number);
    expect(DB::table('document_issues')->count())->toBe(1);
    // Another key on a final is a stale draft.
    $this->postJson("/documents/{$document->id}/finalize", ['version' => $final->version, 'client_uuid' => (string) Str::uuid()])->assertStatus(409);
})->group('T-DOC-03');

test('a stale draft version is refused with 409 and the project moves to the next step', function () {
    $project = readyProject();
    $document = createPenawaran($project);
    $this->patch("/documents/{$document->id}", ['version' => 1, 'document_date' => '2026-06-10', 'signatory_id' => $document->signatory_id, 'validity_date' => null, 'notes' => 'baru']);

    $this->postJson("/documents/{$document->id}/finalize", ['version' => 1, 'client_uuid' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('error.code', 'STALE_VERSION');
    expect($document->fresh()->status)->toBe('draft');

    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page->where('nextStep.rule', 4)
        ->where('nextStep.button.href', "/documents/{$document->id}"));
    finalizeDocument($document)->assertOk();
    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page->where('nextStep.rule', 5));

    // BR-13: the client order can now be the final Penawaran plus its approval date.
    $final = $document->fresh();
    $this->post("/projects/{$project->id}/client-order", ['client_order_kind' => 'penawaran_disetujui', 'quotation_id' => $final->id + 999, 'client_order_date' => '2026-06-10'])
        ->assertSessionHasErrors('quotation_id');
    $this->post("/projects/{$project->id}/client-order", ['client_order_kind' => 'penawaran_disetujui', 'quotation_id' => $final->id, 'client_order_date' => '2026-06-10'])
        ->assertSessionHasNoErrors();
    expect($project->fresh()->status->value)->toBe('active')->and($project->fresh()->client_order_number)->toBe($final->number);
})->group('T-DOC-03');

// ─── T-DOC-04 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('a download returns the stored bytes under the number; voided files carry BATAL-; drafts are watermarked; a missing file is an error', function () {
    $draft = createPenawaran(readyProject());
    $draftResponse = $this->get("/documents/{$draft->id}/download")->assertOk();
    expect($draftResponse->headers->get('Content-Disposition'))->toContain('Draf - Penawaran.pdf')
        ->and(pdfPlainText($draftResponse->getContent()))->toContain('DRAF');

    finalizeDocument($draft)->assertOk();
    $final = $draft->fresh();
    $name = str_replace('/', '-', $final->number).' - Penawaran.pdf';
    $response = $this->get("/documents/{$final->id}/download")->assertOk();
    expect(hash('sha256', $response->getContent()))->toBe($final->pdf_sha256)
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="'.$name.'"')
        ->and(ActivityLog::query()->where('action', 'A-DOC-08')->where('subject_id', $final->id)->exists())->toBeTrue();

    $this->post("/documents/{$final->id}/void", ['reason' => 'Penawaran ditarik oleh perusahaan.'])->assertSessionHasNoErrors();
    expect($this->get("/documents/{$final->id}/download")->headers->get('Content-Disposition'))->toContain('BATAL-'.$name);

    Storage::disk('local')->delete($final->pdf_path);
    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/documents/{$final->id}/download"))->toThrow(RuntimeException::class);
})->group('T-DOC-04');

// ─── T-DOC-05 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('a revision keeps the number; the old version stays final until the revision is final, then becomes Direvisi', function () {
    $final = finalPenawaran();
    $this->post("/documents/{$final->id}/revise", ['reason' => 'pendek', 'client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('reason');

    $uuid = (string) Str::uuid();
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Klien meminta tambahan pulpen.', 'client_uuid' => $uuid])->assertRedirect();
    $draft = Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->sole();
    expect($draft->revision)->toBe(1)->and($draft->number)->toBe($final->number)->and($draft->printedNumber())->toBe("{$final->number} (Revisi 1)")
        ->and($final->fresh()->status)->toBe('final');
    // Only one open revision draft.
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Revisi kedua sekaligus.', 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors('reason');
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Klien meminta tambahan pulpen.', 'client_uuid' => $uuid])->assertRedirect("/documents/{$draft->id}");

    $sequence = (int) DB::selectOne('select last_value from document_number_seq')->last_value;
    finalizeDocument($draft)->assertOk()->assertJsonPath('number', "{$final->number} (Revisi 1)");
    expect($final->fresh()->status)->toBe('revised')->and($draft->fresh()->status)->toBe('final')
        ->and($draft->fresh()->sequence)->toBe($final->sequence)
        ->and((int) DB::selectOne('select last_value from document_number_seq')->last_value)->toBe($sequence)
        ->and(DB::table('document_issues')->where('sequence', $final->sequence)->orderBy('revision')->pluck('revision')->all())->toBe([0, 1]);
})->group('T-DOC-05');

test('voiding needs a reason, retires the number for good and removes an open revision draft', function () {
    $final = finalPenawaran();
    $this->post("/documents/{$final->id}/revise", ['reason' => 'Akan direvisi lalu dibatalkan.', 'client_uuid' => (string) Str::uuid()]);
    $this->post("/documents/{$final->id}/void", ['reason' => ''])->assertSessionHasErrors('reason');

    $this->post("/documents/{$final->id}/void", ['reason' => 'Klien membatalkan permintaan.'])
        ->assertSessionHas('inertia.flash_data.toast.message', "Penawaran {$final->number} dibatalkan.");
    $void = $final->fresh();
    expect($void->status)->toBe('void')->and($void->void_reason)->toBe('Klien membatalkan permintaan.')
        ->and(Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->exists())->toBeFalse()
        ->and(DB::table('document_issues')->where('event', 'voided')->where('document_id', $void->id)->value('reason'))->toBe('Klien membatalkan permintaan.');
    $this->post("/documents/{$void->id}/void", ['reason' => 'Dibatalkan untuk kedua kalinya.'])->assertSessionHasErrors('reason');
    $this->post("/documents/{$void->id}/revise", ['reason' => 'Revisi dokumen yang batal.', 'client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('reason');

    // A new Penawaran of the same project gets a new, later number.
    $next = createPenawaran(Project::query()->find($final->project_id));
    expect($next->id)->not->toBe($void->id);
    finalizeDocument($next)->assertOk();
    expect($next->fresh()->sequence)->toBeGreaterThan($void->sequence)->and($next->fresh()->number)->not->toBe($void->number);
})->group('T-DOC-05');

test('a document outside the company scope is not found; an admin sees the correction actions but cannot edit a final', function () {
    $final = finalPenawaran();
    $admin = User::factory()->admin([$this->company->id])->create();
    $outsider = User::factory()->admin([readyCompany('C003')->id])->create();

    $this->actingAs($outsider)->get("/documents/{$final->id}")->assertNotFound();
    $this->actingAs($outsider)->get("/documents/{$final->id}/download")->assertNotFound();
    $this->actingAs($admin)->get("/documents/{$final->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('availability.A-DOC-10.visible', true)->where('availability.A-DOC-05.visible', false));
})->group('T-DOC-02');

// ─── T-NUM-01 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('20 drafts of two companies receive 20 distinct numbers in the permanent format, and duplicates are rejected', function () {
    $second = readyCompany('C002');
    $documents = collect(range(1, 20))->map(fn ($i) => createPenawaran(readyProject($i % 2 ? $this->company : $second, [["Barang {$i}", '1', 1000 * $i]])));
    $documents->each(fn (Document $d) => finalizeDocument($d)->assertOk());

    $finals = Document::query()->whereIn('id', $documents->pluck('id'))->get();
    expect($finals->pluck('sequence')->unique())->toHaveCount(20)
        ->and($finals->pluck('number')->unique())->toHaveCount(20);
    foreach ($finals as $final) {
        $code = $final->company_id === $this->company->id ? 'C001' : 'C002';
        expect($final->number)->toBe(sprintf('LJ/%s/PNW/2026/%06d', $code, $final->sequence));
    }

    [$a, $b] = $finals->take(2)->values();
    expect(rejected(fn () => DB::table('document_issues')->insert(['event' => 'issued', 'number' => 'X', 'sequence' => $a->sequence, 'revision' => 0, 'created_at' => now()])))
        ->toThrow(QueryException::class);
    // A second row with the same sequence and revision cannot become final either.
    $draft = createPenawaran(readyProject());
    expect(rejected(fn () => DB::table('documents')->where('id', $draft->id)->update([
        'status' => 'final', 'number' => $b->number, 'sequence' => $b->sequence, 'issue_year' => 2026, 'template_version' => 1,
        'snapshot' => '{}', 'snapshot_hash' => str_repeat('a', 64), 'source_hash' => str_repeat('a', 64), 'pdf_sha256' => str_repeat('a', 64),
        'pdf_path' => 'x.pdf', 'page_count' => 1, 'finalized_at' => now(),
    ])))->toThrow(QueryException::class);
})->group('T-NUM-01');

test('a rendering failure after the value is drawn keeps the draft, leaves no file and skips the value for good', function () {
    $document = createPenawaran(readyProject());
    spyRenderer(failFinal: true);
    $last = (int) DB::selectOne('select last_value from document_number_seq')->last_value;

    $this->postJson("/documents/{$document->id}/finalize", ['version' => $document->version, 'client_uuid' => (string) Str::uuid()])->assertStatus(500);
    $skipped = (int) DB::selectOne('select last_value from document_number_seq')->last_value;
    expect($skipped)->toBeGreaterThan($last)
        ->and($document->fresh()->status)->toBe('draft')->and($document->fresh()->number)->toBeNull()
        ->and(Storage::disk('local')->allFiles('documents'))->toBe([])
        ->and(DB::table('document_issues')->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-DOC-06')->exists())->toBeFalse();

    spyRenderer();
    finalizeDocument($document)->assertOk();
    $final = $document->fresh();
    expect($final->sequence)->toBeGreaterThan($skipped)
        ->and(Document::query()->where('sequence', $skipped)->exists())->toBeFalse()
        ->and(DB::table('document_issues')->where('sequence', $skipped)->exists())->toBeFalse();
})->group('T-NUM-01');

test('the numbering guard above the register blocks finalizing with NUMBERING_LOCKED', function () {
    $document = createPenawaran(readyProject());
    NumberingGuard::raise(500);

    $this->postJson("/documents/{$document->id}/finalize", ['version' => $document->version, 'client_uuid' => (string) Str::uuid()])
        ->assertStatus(503)->assertJsonPath('error.code', 'NUMBERING_LOCKED');
    expect($document->fresh()->status)->toBe('draft');
})->group('T-NUM-01');

// ─── T-SEC-04 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('the database refuses changes to a final document and its deletion; only final to revised or void is allowed', function () {
    $final = finalPenawaran();
    $row = fn () => DB::table('documents')->where('id', $final->id);

    foreach ([
        ['number' => 'LJ/C001/PNW/2026/999999'], ['snapshot' => '{}'], ['snapshot_hash' => str_repeat('0', 64)],
        ['pdf_sha256' => str_repeat('0', 64)], ['pdf_path' => 'documents/lain.pdf'], ['document_date' => '2026-01-01'],
        ['fields' => '{"notes":"diubah"}'], ['status' => 'draft'], ['sequence' => 1],
    ] as $change) {
        expect(rejected(fn () => $row()->update($change)))->toThrow(QueryException::class, 'cannot');
    }
    expect(rejected(fn () => $row()->delete()))->toThrow(QueryException::class, 'cannot be deleted');

    $row()->update(['status' => 'void', 'void_reason' => 'Dibatalkan untuk uji.', 'voided_at' => now()]);
    expect(rejected(fn () => $row()->update(['void_reason' => 'Alasan lain'])))->toThrow(QueryException::class, 'cannot change')
        ->and(rejected(fn () => $row()->update(['status' => 'final'])))->toThrow(QueryException::class, 'cannot go from');
})->group('T-SEC-04');

test('a document of a cancelled project is neither saved, finalized nor revised, while voiding keeps its own rule', function () {
    $closed = 'Proyek sudah selesai atau batal, jadi tidak bisa diubah.';
    $project = readyProject();
    $final = finalPenawaran($project);
    $this->post("/projects/{$project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasNoErrors();
    expect($project->fresh()->status->value)->toBe('cancelled');

    $this->postJson("/documents/{$final->id}/revise", ['reason' => 'Harga kertas berubah dari pemasok.', 'client_uuid' => (string) Str::uuid()])
        ->assertStatus(422)->assertJsonValidationErrors(['reason' => $closed]);
    expect(Document::query()->where('lineage_id', $final->lineage_id)->count())->toBe(1);
    $page = $this->get("/documents/{$final->id}")->assertOk()->viewData('page')['props'];
    expect($page['availability']['A-DOC-10']['visible'])->toBeFalse();

    // A draft that was opened before the project was cancelled stays as it is.
    $other = readyProject();
    $draft = createPenawaran($other);
    DB::table('projects')->where('id', $other->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Klien membatalkan seluruh pesanan.', 'cancelled_at' => now()]);
    $this->patchJson("/documents/{$draft->id}", ['version' => $draft->version, 'document_date' => '2026-06-09', 'signatory_id' => $draft->signatory_id])
        ->assertStatus(422)->assertJsonValidationErrors(['document' => $closed]);
    finalizeDocument($draft)->assertStatus(422)->assertJsonValidationErrors(['document' => $closed]);
    $after = $draft->fresh();
    expect($after->version)->toBe($draft->version)->and($after->status)->toBe('draft')->and($after->number)->toBeNull()
        ->and($after->document_date->toDateString())->toBe($draft->document_date->toDateString());

    $this->post("/documents/{$final->id}/void", ['reason' => 'Penawaran ditarik oleh perusahaan.'])->assertSessionHasNoErrors();
    expect($final->fresh()->status)->toBe('void');
})->group('T-DOC-05');

test('GAP-014: a final quotation leaves the client and unit open; only the company is fixed (J-03)', function () {
    $project = readyProject();
    $otherClient = Client::factory()->create(['name' => 'Sekolah Contoh Lain', 'address' => 'Jl. Contoh Lain No. 3', 'city' => 'Yogyakarta']);
    $payload = fn (array $overrides = []) => ['company_id' => $project->company_id, 'client_id' => $project->client_id, 'title' => $project->title,
        'channel' => 'reguler', 'version' => $project->fresh()->version, ...$overrides];

    createPenawaran($project);
    $this->patch("/projects/{$project->id}", $payload(['client_id' => $otherClient->id]))->assertSessionHasNoErrors();
    expect($project->fresh()->client_id)->toBe($otherClient->id);

    // J-03: the client is fixed by the first final billing document, not by a final Penawaran (BR-10).
    finalizeDocument(Document::query()->where('project_id', $project->id)->sole())->assertOk();
    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('project.company_locked', true)->where('project.client_lock_reason', null));
    $this->patch("/projects/{$project->id}", $payload(['client_id' => $project->client_id]))->assertSessionHasNoErrors();
    expect($project->fresh()->client_id)->toBe($project->client_id);
})->group('T-PRJ-02');

test('GAP-014: the first final invoice fixes the client and unit; the PIC can still change (J-03)', function () {
    // The scenario brings its own company; C001 is taken by this file's beforeEach.
    $this->s = DeliveryScenario::make('C002');
    BillingActions::prepare($this->s);
    $this->actingAs($this->s->owner);
    $project = $this->s->project;
    $unit = new ClientUnit(['name' => 'SD Contoh']);
    $unit->client_id = $project->client_id;
    $unit->save();
    $contact = new ClientContact(['name' => 'PIC Contoh', 'roles' => ['pic']]);
    $contact->client_id = $project->client_id;
    $contact->save();
    $otherClient = Client::factory()->create(['name' => 'Sekolah Contoh Lain']);
    $payload = fn (array $overrides = []) => ['company_id' => $project->company_id, 'client_id' => $project->client_id, 'title' => $project->title,
        'channel' => 'reguler', 'version' => $project->fresh()->version, ...$overrides];

    // A draft invoice fixes nothing yet.
    $invoice = BillingActions::draft(['kind' => 'full']);
    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page->where('project.client_lock_reason', null));

    BillingActions::finalizeDocument(BillingActions::document($invoice, 'INV'))->assertOk();
    $version = $project->fresh()->version;

    $this->patch("/projects/{$project->id}", $payload(['client_id' => $otherClient->id]))
        ->assertSessionHasErrors(['client_id' => __('projects.client_locked')]);
    $this->patch("/projects/{$project->id}", $payload(['client_unit_id' => $unit->id]))
        ->assertSessionHasErrors(['client_unit_id' => __('projects.client_locked')]);
    expect($project->fresh())->client_id->toBe($unit->client_id)->client_unit_id->toBeNull()->version->toBe($version);

    // Contact and PIC are not part of the lock (J-03, BR-10).
    $this->patch("/projects/{$project->id}", $payload(['client_contact_id' => $contact->id, 'title' => 'Judul baru']))->assertSessionHasNoErrors();
    expect($project->fresh())->client_contact_id->toBe($contact->id)->title->toBe('Judul baru');

    // The dialog keeps client and unit disabled with the reason.
    $this->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
        ->where('project.company_locked', true)->where('project.client_lock_reason', __('projects.client_locked')));
})->group('T-PRJ-02');

test('T-V3-ACTOR keeps the original actor after a rename and another viewer', function () {
    $document = finalPenawaran();
    $entry = ActivityLog::where('project_id', $document->project_id)->where('action', 'A-DOC-06')->latest('id')->firstOrFail();
    $before = $this->owner->name;
    $this->owner->forceFill(['name' => 'Nama Baru'])->save();
    $reader = User::factory()->owner()->create();
    $this->actingAs($reader);
    expect(ActivityPresenter::present($entry->fresh(), $reader)['user_name'])->toBe($before);
    expect($entry->user_id)->toBe($this->owner->id);
    $this->get('/documents/'.$document->id)->assertInertia(fn ($page) => $page->where('document.finalized_by_name', $before));
    expect(ActivityPresenter::present(new ActivityLog(['user_id' => $reader->id, 'action' => 'A-DOC-06', 'occurred_at' => now()]), $reader)['user_name'])->toBe('Pelaku tidak tercatat');
})->group('T-V3-ACTOR');

test('T-V3-SIGNED protects the exact edition, history, replacement reason and company boundary', function () {
    $final = finalPenawaran();
    $path = "/documents/{$final->id}";
    $pdf = Storage::disk('local')->get($final->pdf_path);
    $upload = fn (int $previous = 0, ?string $reason = null) => [
        'upload_signed' => true, 'previous_file' => $previous, 'replacement_reason' => $reason,
        'signed_file' => UploadedFile::fake()->createWithContent('tanda.pdf', $pdf),
    ];
    $this->patch($path, $upload())->assertSessionHasNoErrors();
    $first = DB::table('issued_document_files')->sole();
    $url = $path.'/download?signed='.$first->id;
    expect($this->get($url)->assertOk()->getContent())->toBe($pdf);
    $this->patch($path, $upload())->assertSessionHasErrors('signed_file');
    $this->patch($path, $upload($first->id, '   '))->assertSessionHasErrors('replacement_reason');
    $this->patch($path, $upload($first->id, 'Salinan pindai lengkap'))->assertSessionHasNoErrors();
    $this->post($path.'/revise', ['reason' => 'Penggantian masa berlaku', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    $new = Document::query()->where('lineage_id', $final->lineage_id)->where('revision', 1)->firstOrFail();
    $this->patch('/documents/'.$new->id, $upload())->assertSessionHasErrors('signed_file');
    finalizeDocument($new)->assertOk();
    expect($new->fresh()->number)->toBe($final->number);
    $this->get('/documents/'.$new->id.'/download?signed='.$first->id)->assertNotFound();
    $this->get($url)->assertOk();
    $this->patch($path, $upload())->assertSessionHasErrors('signed_file');
    expect(DB::table('issued_document_files')->where('document_id', $final->id)->count())->toBe(2);
    expect(DB::table('issued_document_files')->where('document_id', $new->id)->count())->toBe(0);
    expect($final->fresh()->snapshot_hash)->toBe($final->snapshot_hash);
    $foreign = User::factory()->create();
    $this->actingAs($foreign)->get($url)->assertNotFound();
})->group('T-V3-SIGNED');

test('T-V3-PROFILE scopes configurable fields, formulas, paper and numbering to future publications', function () {
    $company = $this->company;
    $put = function (string $purpose, array $settings, int $version = 0) use ($company) {
        return $this->withSession(['auth.password_confirmed_at' => time()])->put('/settings/companies/'.$company->id.'/document-texts', [
            'purpose' => $purpose, 'type' => 'PNW', 'settings' => $settings, 'version' => $version,
        ]);
    };
    $original = finalPenawaran();
    $hash = $original->snapshot_hash;
    $layout = [
        'body' => 'Untuk {proyek} oleh {perusahaan}', 'letter' => 'Divisi Usaha', 'orientation' => 'landscape',
        'fields' => [['key' => 'f_kode', 'label' => 'Nomor referensi', 'type' => 'text', 'required' => true]],
        'formula' => 'percent', 'percent' => 25, 'formula_label' => 'Porsi',
    ];
    $put('template', [...$layout, 'body' => '{harga_beli}'])->assertSessionHasErrors('body');
    $put('template', $layout)->assertSessionHasNoErrors();
    $put('template', $layout)->assertSessionHasErrors('profile');
    $series = ['format' => 'CV/{usaha}/{tahun}/{jenis}/{urut}', 'first' => 31, 'digits' => 4, 'cycle' => 'year'];
    $put('series', [...$series, 'format' => 'CV/{urut}'])->assertSessionHasErrors('format');
    $put('series', $series)->assertSessionHasNoErrors();
    $document = createPenawaran(readyProject());
    $preview = $this->withSession(['auth.password_confirmed_at' => time()])->putJson('/settings/companies/'.$company->id.'/document-texts', [
        'purpose' => 'preview', 'type' => 'PNW', 'document' => $document->id, 'settings' => [...$layout, 'title' => 'Penawaran dengan lampiran'],
    ])->assertOk();
    expect(pdfPlainText(base64_decode($preview->json('pdf'), true)))->toContain('PENAWARAN DENGAN LAMPIRAN');
    expect($document->fresh()->number)->toBeNull();
    finalizeDocument($document)->assertUnprocessable();
    $payload = ['document_date' => '2026-06-10', 'version' => $document->version, 'signatory_id' => $document->signatory_id,
        'profile_version' => 1, 'profile_values' => ['f_kode' => 'RUJUKAN-390']];
    $this->patch('/documents/'.$document->id, $payload)->assertSessionHasNoErrors();
    finalizeDocument($document)->assertOk();
    $document->refresh();
    expect($document->number)->toBe('CV/C001/2026/PNW/0031');
    expect($document->snapshot['profile']['amount'])->toBe(intdiv($document->snapshot['totals']['total'] + 2, 4));
    $pdf = Storage::disk('local')->get($document->pdf_path);
    expect(pdfPlainText($pdf))->toContain('RUJUKAN-390')->toContain('Divisi Usaha');
    $put('template', [...$layout, 'body' => 'Isi baru'], 1)->assertSessionHasNoErrors();
    expect($original->fresh()->snapshot_hash)->toBe($hash);
    expect($document->fresh()->snapshot['profile']['body'])->not->toBe('Isi baru');
    expect(Storage::disk('local')->get($document->pdf_path))->toBe($pdf);
    $other = readyCompany('C009');
    $this->actingAs($this->owner->fresh());
    expect(finalPenawaran(readyProject($other))->number)->toStartWith('LJ/C009/PNW/');
})->group('T-V3-PROFILE');

<?php

use App\Domain\Documents\DocumentRenderer;
use App\Domain\Documents\RenderedPdf;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Company;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DOC-04 the ZIP of a project (A-DOC-09, docs/05 §5.4): only the latest final, non-voided version of each document of
 * THIS project, plus the uploads the pack requires and the issuing company's own company documents. Read from the stored
 * files, SHA-256 verified, never rendered again.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner)->withSession(['auth.password_confirmed_at' => time()]);
});

/** @return array<string, string> the entries of the downloaded ZIP: name => bytes */
function zipEntries(TestResponse $response): array
{
    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[$zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }
    $zip->close();
    @unlink($path);
    ksort($entries);

    return $entries;
}

function zipPdf(string $label): UploadedFile
{
    return UploadedFile::fake()->createWithContent($label.'.pdf', "%PDF-1.4\n%{$label}\n%%EOF");
}

function zipDraft(string $type, ?Project $project = null): Document
{
    $project ??= test()->s->project;
    test()->post("/projects/{$project->id}/documents", ['type' => $type, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();

    return Document::query()->where('project_id', $project->id)->where('type', $type)->where('status', 'draft')->latest('id')->firstOrFail();
}

function zipFinalize(Document $document): Document
{
    test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->refresh()->version, 'client_uuid' => (string) Str::uuid()])->assertOk();

    return $document->refresh();
}

/**
 * The project of the scenario with: a final Surat Jalan; a Penawaran revised once (the revision is the final one); a
 * final BAST that was voided; a BAPB draft; the pack requiring the client's order and the NPWP.
 *
 * @return array{sj: Document, pnw: Document, pnw0: Document, bast: Document, bapb: Document}
 */
function zipSetup(): array
{
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $project = test()->s->project->refresh();
    test()->put("/projects/{$project->id}/facts", ['version' => $project->version, 'facts' => [
        'location' => 'Gedung Rektorat', 'funding_source' => 'APBD', 'fiscal_year' => '2026',
        'receiver' => ['name' => 'Dra. Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian Umum'],
        'inspection_team' => [['name' => 'Pemeriksa Satu', 'nip' => null, 'position' => 'Ketua Tim']],
    ]])->assertSessionHasNoErrors();

    $sj = Document::query()->where('type', 'SJ')->where('source_id', $delivery->id)->firstOrFail();
    $pnw0 = zipFinalize(zipDraft('PNW'));
    test()->post("/documents/{$pnw0->id}/revise", ['reason' => 'Harga diperbarui sesuai kesepakatan', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $revision = Document::query()->where('lineage_id', $pnw0->lineage_id)->where('status', 'draft')->firstOrFail();
    $pnw = zipFinalize($revision);
    $bast = zipFinalize(zipDraft('BAST'));
    test()->post("/documents/{$bast->id}/void", ['reason' => 'BAST salah cakupan pengiriman'])->assertSessionHasNoErrors();
    $bapb = zipDraft('BAPB');

    test()->put("/projects/{$project->id}/document-pack", ['types' => ['PNW', 'SJ'], 'uploads' => ['pesanan_klien', 'npwp'], 'preset' => 'umum'])->assertSessionHasNoErrors();

    return ['sj' => $sj->refresh(), 'pnw' => $pnw, 'pnw0' => $pnw0->refresh(), 'bast' => $bast->refresh(), 'bapb' => $bapb];
}

function zipUploadProject(Project $project, string $kind, string $label): Attachment
{
    test()->post("/projects/{$project->id}/attachments", ['kind' => $kind, 'file' => zipPdf($label)])->assertSessionHasNoErrors();

    return Attachment::query()->where('project_id', $project->id)->where('kind', $kind)->latest('id')->firstOrFail();
}

function zipUploadCompany(Company $company, string $kind, string $label): Attachment
{
    test()->post("/settings/companies/{$company->id}/files", ['kind' => $kind, 'file' => zipPdf($label)])->assertSessionHasNoErrors();

    return Attachment::query()->where('company_id', $company->id)->whereNull('project_id')->where('kind', $kind)->latest('id')->firstOrFail();
}

test('the ZIP holds the latest final non-voided version of each document and the required uploads, byte for byte', function () {
    $set = zipSetup();
    $order = zipUploadProject($this->s->project, 'pesanan_klien', 'SPK klien');
    zipUploadProject($this->s->project, 'lainnya', 'Catatan lain');
    $npwp = zipUploadCompany($this->s->company, 'npwp', 'NPWP perusahaan');
    zipUploadCompany($this->s->company, 'nib', 'NIB perusahaan');

    $response = $this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk();
    $entries = zipEntries($response);

    $names = [
        'Dokumen/'.str_replace('/', '-', $set['sj']->printedNumber()).' - Surat Jalan.pdf',
        'Dokumen/'.str_replace('/', '-', $set['pnw']->printedNumber()).' - Penawaran.pdf',
        'Unggahan/NPWP - NPWP perusahaan.pdf',
        'Unggahan/Pesanan klien - SPK klien.pdf',
    ];
    sort($names);
    expect(array_keys($entries))->toBe($names)
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="'.$this->s->project->number.' - Paket dokumen.zip"')
        ->and($response->headers->get('Content-Type'))->toBe('application/zip');

    // The voided BAST, the revised Penawaran (the first version) and the BAPB draft are not in the package.
    expect(array_filter(array_keys($entries), fn (string $n) => str_contains($n, 'BAST') || str_contains($n, 'BAPB') || str_contains($n, 'BATAL')))->toBe([])
        ->and($set['pnw0']->status)->toBe('revised')->and($set['pnw']->revision)->toBe(1)
        ->and($set['pnw']->number)->toBe($set['pnw0']->number);

    // Every entry is the stored file: the same SHA-256 as its record (the PDFs were not rendered again).
    $bySha = array_map(fn (string $bytes) => hash('sha256', $bytes), $entries);
    expect($bySha['Dokumen/'.str_replace('/', '-', $set['sj']->printedNumber()).' - Surat Jalan.pdf'])->toBe($set['sj']->pdf_sha256)
        ->and($bySha['Dokumen/'.str_replace('/', '-', $set['pnw']->printedNumber()).' - Penawaran.pdf'])->toBe($set['pnw']->pdf_sha256)
        ->and($bySha['Unggahan/Pesanan klien - SPK klien.pdf'])->toBe($order->sha256)
        ->and($bySha['Unggahan/NPWP - NPWP perusahaan.pdf'])->toBe($npwp->sha256);

    $log = DB::table('activity_log')->where('action', 'A-DOC-09')->get();
    expect($log)->toHaveCount(1)->and($log[0]->subject_id)->toBe($this->s->project->id);
})->group('T-DOC-04');

test('nothing of another project or another company gets into the ZIP', function () {
    zipSetup();
    zipUploadProject($this->s->project, 'pesanan_klien', 'SPK proyek ini');
    zipUploadCompany($this->s->company, 'npwp', 'NPWP perusahaan ini');

    $otherCompany = Company::factory()->create(['code' => 'C002', 'legal_name' => 'CV Contoh C002']);
    zipUploadCompany($otherCompany, 'npwp', 'NPWP perusahaan lain');
    $other = Project::factory()->for($this->s->company)->for(Client::factory()->create(['address' => 'Jl. Klien Lain No. 4', 'city' => 'Sleman']))->withItems([['Kertas A4', '10', 58_000]])->create(['title' => 'Proyek lain']);
    zipUploadProject($other, 'pesanan_klien', 'SPK proyek lain');
    zipFinalize(zipDraft('PNW', $other));

    $entries = zipEntries($this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk());
    $files = implode('|', array_keys($entries));

    expect($files)->toContain('SPK proyek ini')->and($files)->toContain('NPWP perusahaan ini')
        ->and($files)->not->toContain('SPK proyek lain')->and($files)->not->toContain('NPWP perusahaan lain')
        ->and(count(array_filter(array_keys($entries), fn (string $n) => str_starts_with($n, 'Dokumen/'))))->toBe(2)
        ->and(count($entries))->toBe(4);
})->group('T-DOC-04');

test('the ZIP never renders a document again', function () {
    zipSetup();
    $this->app->instance(DocumentRenderer::class, new class implements DocumentRenderer
    {
        public function render(array $snapshot, bool $draft, array $images = []): RenderedPdf
        {
            throw new RuntimeException('The ZIP must not render.');
        }
    });

    $entries = zipEntries($this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk());

    expect(array_keys($entries))->toHaveCount(2);
})->group('T-DOC-04');

test('a stored file that is missing or altered fails the whole ZIP and says so; nothing is skipped', function () {
    $set = zipSetup();
    $disk = Storage::disk('local');

    $original = $disk->get($set['pnw']->pdf_path);
    $disk->put($set['pnw']->pdf_path, $original.'tampered');
    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Gagal menyiapkan ZIP. Coba lagi.']);

    $disk->delete($set['pnw']->pdf_path);
    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertRedirect()->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $disk->put($set['pnw']->pdf_path, $original);
    zipEntries($this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk());
    expect(DB::table('activity_log')->where('action', 'A-DOC-09')->count())->toBe(1);
})->group('T-DOC-04');

test('a required upload that was altered on disk fails the ZIP too', function () {
    zipSetup();
    $order = zipUploadProject($this->s->project, 'pesanan_klien', 'SPK klien');
    Storage::disk('local')->put($order->path, 'bukan berkas asli');

    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertRedirect()->assertSessionHas('inertia.flash_data.toast.type', 'error');
})->group('T-DOC-04');

test('a project without a final document has no ZIP and says why', function () {
    zipDraft('PNW');

    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Belum ada dokumen final.']);
    expect(DB::table('activity_log')->where('action', 'A-DOC-09')->count())->toBe(0);
})->group('T-DOC-04');

test('the ZIP is scoped: a project of another company is a 404 for an admin who is not granted it', function () {
    zipSetup();

    $this->actingAs(User::factory()->admin()->create());
    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertNotFound();

    $this->actingAs(User::factory()->admin($this->s->company)->create());
    zipEntries($this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk());
})->group('T-DOC-04');

test('names inside the ZIP are safe and unique', function () {
    zipSetup();
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['PNW', 'SJ'], 'uploads' => ['pesanan_klien', 'hps'], 'preset' => 'umum'])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->s->project->id}/attachments", ['kind' => 'pesanan_klien', 'file' => UploadedFile::fake()->createWithContent('../../etc/spk:1?.pdf', "%PDF-1.4\n%a\n%%EOF")])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->s->project->id}/attachments", ['kind' => 'pesanan_klien', 'file' => UploadedFile::fake()->createWithContent('../../etc/spk:1?.pdf', "%PDF-1.4\n%b\n%%EOF")])->assertSessionHasNoErrors();

    $names = array_keys(zipEntries($this->get("/projects/{$this->s->project->id}/documents/zip")->assertOk()));
    $uploads = array_values(array_filter($names, fn (string $n) => str_starts_with($n, 'Unggahan/')));

    expect($uploads)->toHaveCount(2)->and($uploads[0])->not->toContain('..')->and(substr_count($uploads[0], '/'))->toBe(1)
        ->and(implode('|', $uploads))->toContain('(2)')->and(array_unique($names))->toHaveCount(count($names));
})->group('T-DOC-04');

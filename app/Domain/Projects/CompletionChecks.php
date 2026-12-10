<?php

namespace App\Domain\Projects;

use App\Domain\Documents\DocumentPack;
use App\Domain\Documents\DocumentType;
use App\Models\Attachment;
use App\Models\Project;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * The completion checks of a project (BR-90, docs/05 §3 rule 15): everything delivered or handed over, the invoiced total
 * equal to the project value, every invoice *Lunas*, every required pack document final, every required upload present
 * and no draft delivery or invoice left. Pure reads over the facts of the project: a caller that completes the project
 * runs it under the project row lock, so the answer cannot change before the status does.
 */
final class CompletionChecks
{
    public const KEYS = ['delivered', 'invoiced', 'settled', 'documents', 'uploads', 'drafts'];

    /**
     * @return list<array{key: string, name: string, label: string, ok: bool, detail: string|null}>
     */
    public static function for(Project $project): array
    {
        return [
            self::delivered($project),
            self::invoiced($project),
            self::settled($project),
            ...self::pack($project),
            self::drafts($project),
        ];
    }

    /** @param  list<array{ok: bool}>  $checks */
    public static function passes(array $checks): bool
    {
        return array_all($checks, fn (array $check) => $check['ok']);
    }

    /**
     * @param  list<array{key: string, name: string, label: string, ok: bool, detail: string|null}>  $checks
     * @return list<array{key: string, name: string, label: string, ok: bool, detail: string|null}>
     */
    public static function failing(array $checks): array
    {
        return array_values(array_filter($checks, fn (array $check) => ! $check['ok']));
    }

    /**
     * The failing checks as `{daftar}` of A-PRJ-09 and A-PRJ-10: their short names, in order.
     *
     * @param  list<array{ok: bool, name: string}>  $checks
     */
    public static function list(array $checks): string
    {
        return implode(', ', array_map(fn (array $check) => $check['name'], array_filter($checks, fn (array $check) => ! $check['ok'])));
    }

    /** Every item delivered or handed over (net of posted returns) and every Surat Jalan confirmed received. */
    private static function delivered(Project $project): array
    {
        $items = DB::table('project_items')->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get(['id', 'name', 'quantity', 'unit']);
        $delivered = ProjectProgress::delivered($items->pluck('id')->map(fn ($id) => (int) $id)->all());
        $left = [];
        foreach ($items as $item) {
            $rest = BigDecimal::of((string) $item->quantity)->minus($delivered[(int) $item->id] ?? '0');
            if ($rest->isPositive()) {
                $left[] = sprintf('%s %s %s', $item->name, Quantity::format((string) $rest->toScale(3)), $item->unit);
            }
        }
        $unconfirmed = DB::table('deliveries')->where('project_id', $project->id)->where('kind', 'goods')->where('status', 'sent')->count();

        $details = [];
        if ($items->isEmpty()) {
            $details[] = 'Proyek belum punya barang.';
        }
        if ($left !== []) {
            $details[] = 'Belum terkirim: '.self::some($left).'.';
        }
        if ($unconfirmed > 0) {
            $details[] = "{$unconfirmed} Surat Jalan belum dikonfirmasi diterima.";
        }

        return self::check('delivered', 'pengiriman', 'Semua barang sudah dikirim atau diserahterimakan', $details);
    }

    /** *Nilai ditagih* (final, non-voided invoices) equals *Nilai proyek* (01-PRODUCT §6). */
    private static function invoiced(Project $project): array
    {
        $value = ProjectTotals::of($project)->total;
        $invoiced = (int) DB::table('invoices')->where('project_id', $project->id)->where('status', 'final')->sum('total');

        return self::check('invoiced', 'total tagihan', 'Total tagihan sama dengan nilai proyek',
            $invoiced === $value ? [] : ['Ditagih Rp '.number_format($invoiced, 0, ',', '.').' dari nilai proyek Rp '.number_format($value, 0, ',', '.').'.']);
    }

    /** Every final, non-voided invoice is *Lunas* (derived by the `invoice_balances` view, BR-71). */
    private static function settled(Project $project): array
    {
        $open = DB::table('invoices as i')->leftJoin('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->where('i.project_id', $project->id)->where('i.status', 'final')
            ->where(fn ($w) => $w->whereNull('b.payment_status')->orWhere('b.payment_status', '<>', 'paid'))->count();

        return self::check('settled', 'pembayaran', 'Semua tagihan lunas', $open === 0 ? [] : ["{$open} tagihan belum lunas."]);
    }

    /**
     * The required pack documents are final, and the required uploads are present (the saved pack of A-DOC-01; a project
     * without a saved pack requires nothing).
     *
     * @return list<array{key: string, name: string, label: string, ok: bool, detail: string|null}>
     */
    private static function pack(Project $project): array
    {
        $pack = is_array($project->pack) ? DocumentPack::shape($project->pack) : ['types' => [], 'uploads' => []];
        $finalTypes = DB::table('documents')->where('project_id', $project->id)->where('status', 'final')->distinct()->pluck('type')->all();
        $projectKinds = DB::table('attachments')->where('project_id', $project->id)->distinct()->pluck('kind')->all();
        $companyKinds = DB::table('attachments')->whereNull('project_id')->where('company_id', $project->company_id)->distinct()->pluck('kind')->all();

        $documents = array_map(
            fn (string $type) => DocumentType::of($type)->label,
            array_values(array_filter($pack['types'], fn (string $type) => ! in_array($type, $finalTypes, true))),
        );
        $labels = DocumentPack::uploadLabels();
        $uploads = [];
        foreach ($pack['uploads'] as $kind) {
            $have = array_key_exists($kind, Attachment::COMPANY_KINDS) ? $companyKinds : $projectKinds;
            if (! in_array($kind, $have, true)) {
                $uploads[] = $labels[$kind] ?? $kind;
            }
        }

        return [
            self::check('documents', 'dokumen paket', 'Semua dokumen paket sudah final', $documents === [] ? [] : ['Belum final: '.self::some($documents).'.']),
            self::check('uploads', 'unggahan', 'Semua unggahan yang diperlukan ada', $uploads === [] ? [] : ['Belum diunggah: '.self::some($uploads).'.']),
        ];
    }

    /** No draft delivery or invoice is left. */
    private static function drafts(Project $project): array
    {
        $deliveries = DB::table('deliveries')->where('project_id', $project->id)->where('status', 'draft')->count();
        $invoices = DB::table('invoices')->where('project_id', $project->id)->where('status', 'draft')->count();
        $details = array_values(array_filter([
            $deliveries > 0 ? "{$deliveries} draf pengiriman" : null,
            $invoices > 0 ? "{$invoices} draf tagihan" : null,
        ]));

        return self::check('drafts', 'draf', 'Tidak ada draf pengiriman atau tagihan', $details === [] ? [] : [implode(', ', $details).'.']);
    }

    /**
     * @param  list<string>  $details  What is missing; empty when the check passes.
     * @return array{key: string, name: string, label: string, ok: bool, detail: string|null}
     */
    private static function check(string $key, string $name, string $label, array $details): array
    {
        return ['key' => $key, 'name' => $name, 'label' => $label, 'ok' => $details === [], 'detail' => $details === [] ? null : implode(' ', $details)];
    }

    /** The first three names, then how many more. @param  list<string>  $names */
    private static function some(array $names): string
    {
        $shown = array_slice($names, 0, 3);
        $more = count($names) - count($shown);

        return implode(', ', $shown).($more > 0 ? " dan {$more} lainnya" : '');
    }
}

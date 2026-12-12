<?php

namespace App\Domain\Stock;

use App\Domain\Numbering\RecordNumber;
use App\Enums\ProjectStatus;
use App\Exceptions\InsufficientStock;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * *Keluarkan barang* (BR-105, A-STK-03) and the cancellation of an issue (A-STK-02). One BK record per save, one ledger
 * movement per line at the moving-average value (BR-102). Locks follow docs/02 §9: project, stock record, balances in
 * ascending product order, then the BK counter. The availability is checked after the balance locks, so two parallel
 * issues of the same stock can never both pass (BR-103).
 */
final class Issuing
{
    /**
     * Why a product cannot be issued (IS-12), or null when it can: active goods with *Lacak stok*.
     */
    public static function unusable(?Product $product): ?string
    {
        if ($product === null) {
            return Copy::fill(__('stock.not_tracked'), ['barang' => 'Barang']);
        }
        if (! $product->is_active) {
            return Copy::fill(__('stock.inactive'), ['barang' => $product->name]);
        }
        if ($product->kind !== 'goods') {
            return Copy::fill(__('stock.service'), ['barang' => $product->name]);
        }
        if (! $product->track_stock) {
            return Copy::fill(__('stock.not_tracked'), ['barang' => $product->name]);
        }

        return null;
    }

    /**
     * Saves one issue inside the caller's transaction (A-STK-03). Lines: `product_id` and `quantity` (> 0, canonical).
     *
     * @param  array{company_id: int, reason: string, project_id: ?int, note: ?string, record_date: string, client_uuid: string, lines: list<array{product_id: int, quantity: string}>}  $data
     */
    public static function store(array $data, User $user): StockRecord
    {
        $project = null;
        if ($data['reason'] === 'project') {
            /** @var Project|null $project */
            $project = Project::query()->whereKey((int) $data['project_id'])->lock('for no key update')->first();
            if ($project === null || $project->company_id !== $data['company_id']) {
                throw ValidationException::withMessages(['project_id' => __('stock.issue_project_missing')]);
            }
            if ($project->status !== ProjectStatus::Active) {
                throw ValidationException::withMessages(['project_id' => __('stock.issue_project_closed')]);
            }
        }
        $company = Company::query()->whereKey($data['company_id'])->lock('for share')->firstOrFail();

        $products = Product::query()->whereIn('id', array_column($data['lines'], 'product_id'))->get()->keyBy('id');
        $errors = [];
        foreach ($data['lines'] as $i => $line) {
            $problem = self::unusable($products->get($line['product_id']));
            if ($problem !== null) {
                $errors["lines.{$i}.product_id"] = $problem;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $ids = array_column($data['lines'], 'product_id');
        StockLedger::lock($company->id, $ids);
        $needed = [];
        foreach ($data['lines'] as $line) {
            $needed[$line['product_id']] = $line['quantity'];
        }
        $short = StockLedger::shortages($company->id, $needed);
        if ($short !== []) {
            throw new InsufficientStock($short);
        }

        $year = (int) substr($data['record_date'], 0, 4);
        $number = RecordNumber::stockRecord($company, 'BK', $year);

        // Inserted directly so posted_at is the exact transaction time the lines trigger compares with.
        $record = StockRecord::query()->findOrFail(DB::table('stock_records')->insertGetId([
            'company_id' => $company->id,
            'type' => 'issue',
            'status' => 'posted',
            'number' => $number,
            'period_key' => (string) $year,
            'sequence' => (int) substr((string) strrchr($number, '-'), 1),
            'record_date' => $data['record_date'],
            'reason' => $data['reason'],
            'project_id' => $project?->id,
            'note' => $data['note'],
            'posted_at' => DB::raw('now()'),
            'posted_by' => $user->id,
            'client_uuid' => $data['client_uuid'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        foreach ($data['lines'] as $position => $input) {
            $line = new StockRecordLine;
            $line->forceFill([
                'stock_record_id' => $record->id,
                'position' => $position + 1,
                'product_id' => $input['product_id'],
                'quantity' => (string) BigDecimal::of($input['quantity'])->toScale(3),
            ])->save();
            $moved = StockLedger::decrease('issue', ['stock_record_line_id' => $line->id], $company->id, $input['product_id'],
                $input['quantity'], $data['record_date'], $user->id, $project?->id);
            if ($moved['incomplete']) {
                $line->forceFill(['cost_incomplete' => true])->save();
            }
        }

        Activity::log('A-STK-03', $record, [
            'number' => [null, $number],
            'reason' => [null, $data['reason']],
            'lines' => [null, count($data['lines'])],
        ], companyId: $company->id, projectId: $project?->id, userId: $user->id);

        return $record->refresh();
    }

    /**
     * Cancels a posted issue (A-STK-02): puts back exactly the quantities and values its movements removed, as new
     * movements that name the ones they reverse (BR-102, BR-105). The project cost falls by the same value (BR-83), so
     * the project must still be running.
     */
    public static function cancel(StockRecord $record, string $reason, User $user): void
    {
        // JOGJA-NEW-03: the cancellation lowers the project cost, so it follows the lock order of docs/02 §9 (project
        // first) and, like the issue itself, needs a running project: a Batal or Selesai project keeps its cost.
        if ($record->project_id !== null) {
            $project = Project::query()->whereKey($record->project_id)->lock('for no key update')->firstOrFail();
            if ($project->status !== ProjectStatus::Active) {
                throw ValidationException::withMessages(['reason' => __('stock.issue_project_closed')]);
            }
        }
        $locked = StockRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== 'posted' || $locked->type !== 'issue') {
            throw ValidationException::withMessages(['reason' => __('stock.not_posted')]);
        }
        $moves = DB::table('stock_movements as m')->join('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
            ->where('l.stock_record_id', $locked->id)->where('m.kind', 'issue')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as r')->whereColumn('r.reverses_movement_id', 'm.id'))
            ->orderBy('m.product_id')->orderBy('m.id')
            ->get(['m.id', 'm.product_id', 'm.stock_record_line_id']);
        StockLedger::lock($locked->company_id, $moves->pluck('product_id')->map(fn ($id) => (int) $id)->all());

        $locked->forceFill([
            'status' => 'cancelled',
            'cancel_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => $user->id,
            'version' => $locked->version + 1,
            'updated_by' => $user->id,
        ])->save();
        $today = BusinessDate::today();
        foreach ($moves as $move) {
            StockLedger::reverse((int) $move->id, 'issue_cancel', ['stock_record_line_id' => (int) $move->stock_record_line_id], $today, $user->id);
        }
        Activity::log('A-STK-02', $locked, ['status' => ['posted', 'cancelled']], $reason,
            companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
    }
}

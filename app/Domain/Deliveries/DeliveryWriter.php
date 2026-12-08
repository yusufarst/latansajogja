<?php

namespace App\Domain\Deliveries;

use App\Domain\Attachments\ProjectUploads;
use App\Domain\Documents\DocumentDrafts;
use App\Enums\ProjectStatus;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\StaleVersion;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Quantity;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goods deliveries and service handovers (BR-50, BR-51, BR-53; A-DLV-01, A-DLV-02, A-DLV-03, A-DLV-07). Every write
 * runs under the project row lock (docs/02 §9, lock order 1), so the quantities that may still go out are read after
 * the lock and two parallel deliveries for the last unit cannot both succeed (invariant of BR-51). A repeat of the
 * same `client_uuid` returns the first result; a different payload with it is 409.
 */
final class DeliveryWriter
{
    /**
     * A-DLV-01: a goods delivery as a draft with its Surat Jalan draft. Returns [delivery, created].
     *
     * @param  array{send_date: string, address: ?string, recipient_name: ?string, notes: ?string, client_uuid: string, lines: list<array{project_item_id: int, quantity: string, source: ?string, serial_numbers: ?string}>}  $data
     * @return array{0: Delivery, 1: bool}
     */
    public static function create(Project $project, array $data, User $user): array
    {
        $first = self::existing($project, $data);
        if ($first !== null) {
            return [$first, false];
        }

        try {
            return Tx::run(function () use ($project, $data, $user): array {
                $locked = self::lockProject($project);
                // A repeat that waited for the lock finds the first result before any remainder is computed.
                if (($again = self::existing($project, $data)) !== null) {
                    return [$again, false];
                }
                $lines = self::plan($locked, 'goods', $data['lines'], null);

                $delivery = new Delivery([
                    'kind' => 'goods',
                    'status' => 'draft',
                    'send_date' => $data['send_date'],
                    'address' => $data['address'],
                    'recipient_name' => $data['recipient_name'],
                    'notes' => $data['notes'],
                ]);
                $delivery->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ])->save();
                self::saveLines($delivery, $lines);
                DocumentDrafts::createDeliveryNote($delivery, $user);
                Activity::log('A-DLV-01', $delivery, [
                    'status' => [null, 'draft'],
                    'lines' => [null, count($lines).' barang'],
                ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

                return [$delivery, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($project, $data) ?? throw $e, false];
        }
    }

    /**
     * A-DLV-02: saves the draft (its lines are replaced as a whole) and keeps its Surat Jalan draft in step.
     *
     * @param  array{version: int, send_date: string, address: ?string, recipient_name: ?string, notes: ?string, lines: list<array{project_item_id: int, quantity: string, source: ?string, serial_numbers: ?string}>}  $data
     */
    public static function update(Delivery $delivery, array $data, User $user): Delivery
    {
        return Tx::run(function () use ($delivery, $data, $user): Delivery {
            $project = self::lockProject($delivery->project);
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['delivery' => __('deliveries.not_draft')]);
            }
            StaleVersion::check($data['version'], $locked->version, $locked->editor?->name);
            $lines = self::plan($project, 'goods', $data['lines'], $locked->id);

            $locked->fill([
                'send_date' => $data['send_date'],
                'address' => $data['address'],
                'recipient_name' => $data['recipient_name'],
                'notes' => $data['notes'],
            ]);
            $changes = Activity::diff($locked, ['send_date', 'address', 'recipient_name', 'notes']);
            // The version always rises, so another open form sees even a save that only moved lines.
            $locked->version = $locked->version + 1;
            $locked->save();
            DeliveryLine::query()->where('delivery_id', $locked->id)->delete();
            self::saveLines($locked, $lines);

            DocumentDrafts::syncDeliveryNote($locked);
            Activity::log('A-DLV-02', $locked, [...$changes, 'lines' => [null, count($lines).' barang']],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** A-DLV-03: deletes the draft with its Surat Jalan draft; the quantities return to the remainder. */
    public static function destroy(Delivery $delivery, User $user): void
    {
        Tx::run(function () use ($delivery, $user): void {
            self::lockProject($delivery->project, closedOk: true);
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['delivery' => __('deliveries.not_draft')]);
            }
            Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->where('source_id', $locked->id)
                ->where('status', 'draft')->delete();
            Activity::log('A-DLV-03', $locked, ['status' => ['draft', null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
            DeliveryLine::query()->where('delivery_id', $locked->id)->delete();
            $locked->delete();
        });
    }

    /**
     * A-DLV-07: a service handover, recorded as received at once (BR-52); it has no Surat Jalan. The optional photo is
     * stored in the same transaction as a *Foto serah terima* upload.
     *
     * @param  array{date: string, recipient_name: string, notes: ?string, client_uuid: string, lines: list<array{project_item_id: int, quantity: string, source?: ?string, serial_numbers?: ?string}>}  $data
     * @return array{0: Delivery, 1: bool}
     */
    public static function createHandover(Project $project, array $data, ?UploadedFile $photo, User $user): array
    {
        $first = self::existingHandover($project, $data);
        if ($first !== null) {
            return [$first, false];
        }

        try {
            return Tx::run(function () use ($project, $data, $photo, $user): array {
                $locked = self::lockProject($project);
                if (($again = self::existingHandover($project, $data)) !== null) {
                    return [$again, false];
                }
                $lines = self::plan($locked, 'service', $data['lines'], null);

                $attachment = $photo === null ? null : ProjectUploads::store($locked, $photo, 'foto_serah_terima', $user, [
                    'reference_number' => null,
                    'reference_date' => $data['date'],
                ]);
                $delivery = new Delivery([
                    'kind' => 'service',
                    'status' => 'received',
                    'send_date' => $data['date'],
                    'recipient_name' => $data['recipient_name'],
                    'received_date' => $data['date'],
                    'received_by' => $data['recipient_name'],
                    'notes' => $data['notes'],
                    'receipt_attachment_id' => $attachment?->id,
                ]);
                $delivery->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ])->save();
                self::saveLines($delivery, $lines);
                Activity::log('A-DLV-07', $delivery, [
                    'status' => [null, 'received'],
                    'lines' => [null, count($lines).' jasa'],
                ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

                return [$delivery, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existingHandover($project, $data) ?? throw $e, false];
        }
    }

    /**
     * Validates the lines against the remainder of each item after the project lock and returns them normalised.
     * Quantities per item: ordered − net delivered (drafts included, the delivery being edited excepted); an item the
     * delivery already carries is checked against what is left without it (BR-51).
     *
     * @param  list<array{project_item_id: int, quantity: string, source?: ?string, serial_numbers?: ?string}>  $input
     * @return list<array{item: ProjectItem, quantity: string, source: string, serial_numbers: ?string}>
     */
    public static function plan(Project $project, string $kind, array $input, ?int $exceptDeliveryId): array
    {
        $items = ProjectItem::query()->where('project_id', $project->id)->with('product:id,track_stock,is_active')->get()->keyBy('id');
        $remaining = DeliveryProgress::remaining($items, $exceptDeliveryId);
        $errors = [];
        $planned = [];
        $seen = [];
        foreach ($input as $i => $line) {
            $item = $items->get((int) $line['project_item_id']);
            if ($item === null) {
                $errors["lines.{$i}.project_item_id"] = __('deliveries.item_unknown');

                continue;
            }
            if (isset($seen[$item->id])) {
                $errors["lines.{$i}.project_item_id"] = __('deliveries.duplicate_line');

                continue;
            }
            $seen[$item->id] = true;
            if ($item->kind !== $kind) {
                $errors["lines.{$i}.project_item_id"] = Copy::fill(__($kind === 'goods' ? 'deliveries.item_not_goods' : 'deliveries.item_not_service'), ['barang' => $item->name]);

                continue;
            }
            $quantity = BigDecimal::of($line['quantity']);
            if ($quantity->isLessThanOrEqualTo(0)) {
                $errors["lines.{$i}.quantity"] = __('projects.quantity_format');

                continue;
            }
            if ($quantity->isGreaterThan($remaining[$item->id])) {
                $errors["lines.{$i}.quantity"] = Copy::fill(__('deliveries.over_remainder'), [
                    'n' => Quantity::format($remaining[$item->id]),
                    'satuan' => $item->unit,
                ]);

                continue;
            }
            $tracked = (bool) $item->product?->track_stock;
            $source = $kind === 'service' ? 'direct' : ($line['source'] ?? ($tracked ? 'stock' : 'direct'));
            if ($source === 'stock' && ! $tracked) {
                $errors["lines.{$i}.source"] = Copy::fill(__('deliveries.not_tracked'), ['barang' => $item->name]);

                continue;
            }
            $serial = isset($line['serial_numbers']) ? trim((string) $line['serial_numbers']) : '';
            $planned[] = [
                'item' => $item,
                'quantity' => (string) $quantity->toScale(3),
                'source' => $source,
                'serial_numbers' => $serial === '' ? null : $serial,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        if ($planned === []) {
            throw ValidationException::withMessages(['lines' => __('deliveries.no_lines')]);
        }

        return $planned;
    }

    /** Locks the project row (lock order 1) and requires it to be running (BR-50). */
    public static function lockProject(Project $project, bool $closedOk = false): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
        if (! $closedOk && $locked->status !== ProjectStatus::Active) {
            throw ValidationException::withMessages(['delivery' => __('deliveries.project_not_running')]);
        }

        return $locked;
    }

    /**
     * Locks the project row (lock order 1) for an action on an existing delivery (receipt, cancellation, return):
     * allowed while the project is not cancelled, so a finished project's deliveries can still be corrected.
     */
    public static function lockOpenProject(int $projectId): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($projectId)->lock('for no key update')->firstOrFail();
        if ($locked->status === ProjectStatus::Cancelled) {
            throw ValidationException::withMessages(['delivery' => __('projects.closed')]);
        }

        return $locked;
    }

    /** @param  list<array{item: ProjectItem, quantity: string, source: string, serial_numbers: ?string}>  $lines */
    private static function saveLines(Delivery $delivery, array $lines): void
    {
        foreach ($lines as $position => $line) {
            $row = new DeliveryLine([
                'position' => $position + 1,
                'quantity' => $line['quantity'],
                'source' => $line['source'],
                'serial_numbers' => $line['serial_numbers'],
            ]);
            $row->forceFill(['delivery_id' => $delivery->id, 'project_item_id' => $line['item']->id])->save();
        }
    }

    /** The delivery this `client_uuid` already created, or a 409 when it was made for something else. */
    private static function existing(Project $project, array $data): ?Delivery
    {
        $first = Delivery::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        if ($first->project_id !== $project->id || $first->kind !== 'goods'
            || self::fingerprintOf($first) !== self::fingerprint($data['send_date'], $data['address'], $data['recipient_name'], $data['notes'], $data['lines'])) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }

    private static function existingHandover(Project $project, array $data): ?Delivery
    {
        $first = Delivery::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        if ($first->project_id !== $project->id || $first->kind !== 'service'
            || self::fingerprintOf($first) !== self::fingerprint($data['date'], null, $data['recipient_name'], $data['notes'], $data['lines'], true)) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }

    /** The content of a request, so the same key with another content is recognised. */
    private static function fingerprint(string $date, ?string $address, ?string $recipient, ?string $notes, array $lines, bool $service = false): string
    {
        $normalised = array_map(fn (array $l) => [
            (int) $l['project_item_id'],
            (string) BigDecimal::of($l['quantity'])->toScale(3),
            $service ? 'direct' : ($l['source'] ?? ''),
            trim((string) ($l['serial_numbers'] ?? '')),
        ], $lines);
        usort($normalised, fn ($a, $b) => $a[0] <=> $b[0]);

        return hash('sha256', json_encode([$date, self::blank($address), self::blank($recipient), self::blank($notes), $normalised], JSON_THROW_ON_ERROR));
    }

    private static function fingerprintOf(Delivery $delivery): string
    {
        $lines = DB::table('delivery_lines')->where('delivery_id', $delivery->id)->orderBy('project_item_id')->get()
            ->map(fn ($l) => [
                'project_item_id' => (int) $l->project_item_id,
                'quantity' => (string) $l->quantity,
                'source' => $l->source,
                'serial_numbers' => $l->serial_numbers,
            ])->all();

        return self::fingerprint($delivery->send_date->toDateString(), $delivery->address, $delivery->recipient_name, $delivery->notes, $lines, $delivery->kind === 'service');
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}

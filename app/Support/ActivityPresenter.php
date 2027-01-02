<?php

namespace App\Support;

use App\Domain\Documents\DocumentType;
use App\Enums\Capability;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * An activity entry as a person reads it (A-PRJ-16, T-AUD-01): who did what and when, the reason, and the key changes
 * as before and after in words. Labels come from the generated action catalogue; the log itself is never altered.
 *
 * Purchase prices are shown only with `purchases.manage` (VR-03): for any other viewer the entries of a purchase or its PO
 * keep who, when and what, without their amounts. The upload and deletion entries of the proof of a supplier payment or a
 * project cost keep who, when and the kind, without the file name and hash.
 */
final class ActivityPresenter
{
    /** Labels of the action IDs whose catalogue label holds a placeholder. */
    private const LABELS = [
        'A-DOC-02' => 'Buat dokumen',
        'A-DLV-06' => 'Batalkan pengiriman atau serah terima',
        'A-STK-02' => 'Batalkan penerimaan atau pengeluaran',
    ];

    private const KEYS = [
        'status' => 'Status', 'number' => 'Nomor', 'title' => 'Judul', 'type' => 'Jenis dokumen', 'kind' => 'Jenis', 'total' => 'Total',
        'subtotal' => 'Subtotal', 'cash' => 'Uang masuk', 'write_off' => 'Piutang dihapus', 'client_order' => 'Pesanan klien',
        'source' => 'Disalin dari', 'billed_date' => 'Tanggal ditagihkan', 'due_date' => 'Jatuh tempo', 'revision' => 'Revisi',
        'drafts_deleted' => 'Draf dihapus', 'failed_checks' => 'Cek yang belum terpenuhi', 'company_id' => 'Perusahaan',
        'client_id' => 'Klien', 'channel' => 'Kanal', 'tax_mode' => 'Mode pajak', 'documents' => 'Dokumen', 'lines' => 'Baris',
        'file' => 'File', 'types' => 'Dokumen paket', 'uploads' => 'Unggahan', 'notes' => 'Catatan', 'client_unit_id' => 'Unit',
        'client_contact_id' => 'PIC', 'quantity' => 'Jumlah', 'unit_price' => 'Harga satuan', 'items' => 'Barang',
        'legacy_reference' => 'Referensi lama', 'effective_date' => 'Tanggal efektif', 'amount' => 'Jumlah', 'project_id' => 'Proyek',
        'deductions' => 'Potongan', 'received_date' => 'Tanggal diterima', 'overpayment' => 'Lebih bayar',
    ];

    private const MONEY = ['total', 'subtotal', 'cash', 'write_off', 'unit_price', 'amount', 'deductions', 'overpayment'];

    /** What identifies a file in the upload entries (A-DOC-14, A-DOC-16). */
    private const FILE = ['file', 'sha256'];

    private const VALUES = [
        'quotation' => 'Penawaran', 'active' => 'Berjalan', 'completed' => 'Selesai', 'completed_with_note' => 'Selesai dengan catatan',
        'cancelled' => 'Batal', 'draft' => 'Draf', 'final' => 'Final', 'revised' => 'Direvisi', 'void' => 'Batal', 'sent' => 'Dikirim',
        'received' => 'Diterima', 'posted' => 'Tercatat', 'ordered' => 'Dipesan', 'partially_received' => 'Diterima sebagian',
        'exclusive' => 'Belum termasuk PPN', 'inclusive' => 'Sudah termasuk PPN', 'none' => 'Tanpa PPN',
        'reguler' => 'Reguler', 'siplah' => 'SIPLAH',
    ];

    /** @return array{id: int, at: string, user_name: string|null, action: string, label: string, reason: string|null, changes: list<array{key: string, label: string, before: string, after: string}>} */
    public static function present(ActivityLog $entry, ?User $viewer = null): array
    {
        $limited = $viewer !== null && ! $viewer->hasCapability(Capability::PurchasesManage);
        $hidden = [
            ...($limited && self::purchaseFacing($entry) ? self::MONEY : []),
            ...($limited && self::internalFile($entry) ? self::FILE : []),
        ];
        $changes = [];
        foreach ((array) ($entry->changes ?? []) as $key => $value) {
            if (in_array((string) $key, $hidden, true)) {
                continue;
            }
            [$before, $after] = is_array($value) && array_is_list($value) && count($value) === 2 ? $value : [null, $value];
            $changes[] = [
                'key' => (string) $key,
                'label' => self::KEYS[$key] ?? Str::ucfirst(str_replace('_', ' ', (string) $key)),
                'before' => self::value((string) $key, $before),
                'after' => self::value((string) $key, $after),
            ];
        }

        return [
            'id' => $entry->id,
            'at' => $entry->occurred_at->toIso8601String(),
            'user_name' => $entry->actor_name ?? ($entry->user_id !== null ? 'Pelaku tidak tercatat' : null),
            'action' => $entry->action,
            'label' => self::label($entry->action, (array) ($entry->changes ?? [])),
            'reason' => $entry->reason,
            'changes' => $changes,
        ];
    }

    /** An entry about a purchase or its PO: its amounts are purchase prices (VR-03). */
    private static function purchaseFacing(ActivityLog $entry): bool
    {
        if (str_starts_with($entry->action, 'A-PUR-') || $entry->subject_type === (new Purchase)->getMorphClass()) {
            return true;
        }

        return $entry->subject_type === (new Document)->getMorphClass() && $entry->subject_id !== null
            && Document::query()->whereKey($entry->subject_id)->where('source_type', 'purchase')->exists();
    }

    /**
     * An entry about the file of a supplier payment or a project cost. The row of a deleted file is gone, so a deleted
     * *Dokumen lain* counts as one: only that kind can lose its link and be deleted.
     */
    private static function internalFile(ActivityLog $entry): bool
    {
        if ($entry->subject_type !== (new Attachment)->getMorphClass() || $entry->subject_id === null) {
            return false;
        }
        $attachment = Attachment::query()->withInternal()->whereKey($entry->subject_id)->first();

        return $attachment !== null ? (bool) $attachment->is_internal : in_array('lainnya', (array) ($entry->changes['kind'] ?? []), true);
    }

    /** @param  array<string, mixed>  $changes */
    public static function label(string $action, array $changes = []): string
    {
        if (str_starts_with($action, 'A-')) {
            $label = self::LABELS[$action] ?? (string) __("actions.{$action}.label");
            if ($action === 'A-DOC-02' && isset($changes['type'][1]) && is_string($changes['type'][1]) && in_array($changes['type'][1], DocumentType::codes(), true)) {
                return 'Buat '.DocumentType::of($changes['type'][1])->label;
            }

            return str_starts_with($label, 'actions.') ? $action : $label;
        }

        return $action;
    }

    private static function value(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if ($key === 'type' && is_string($value) && in_array($value, DocumentType::codes(), true)) {
            return DocumentType::of($value)->label;
        }
        if (in_array($key, self::MONEY, true) && is_numeric($value)) {
            return 'Rp '.number_format((int) $value, 0, ',', '.');
        }
        if ($key === 'drafts_deleted' && is_array($value)) {
            $parts = array_filter([
                ($value['documents'] ?? 0) > 0 ? $value['documents'].' dokumen' : null,
                ($value['invoices'] ?? 0) > 0 ? $value['invoices'].' tagihan' : null,
                ($value['deliveries'] ?? 0) > 0 ? $value['deliveries'].' pengiriman' : null,
            ]);

            return $parts === [] ? 'Tidak ada' : implode(', ', $parts);
        }
        if ($key === 'failed_checks' && is_array($value)) {
            return implode('; ', array_map(fn ($check) => is_array($check) ? (string) ($check['label'] ?? '') : (string) $check, $value));
        }
        if (is_string($value) && isset(self::VALUES[$value])) {
            return self::VALUES[$value];
        }
        if (is_scalar($value)) {
            return Str::limit((string) $value, 160);
        }

        return Str::limit((string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 160);
    }
}

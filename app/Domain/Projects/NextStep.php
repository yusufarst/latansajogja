<?php

namespace App\Domain\Projects;

use App\Support\Quantity;

/**
 * The one rule set behind *Langkah berikutnya*, the current stage and the list's *Langkah* column (docs/05-FLOWS.md
 * §3). Rules are evaluated in order and the first match wins; service-only projects skip rules 6–8.
 */
final class NextStep
{
    public const STAGES = ['items', 'order', 'deliveries', 'billing', 'completion', 'documents'];

    public static function evaluate(ProjectState $s): NextStepResult
    {
        if ($s->closed) {
            return new NextStepResult(1, null, null, null, 'completion');
        }
        if ($s->itemCount === 0) {
            return new NextStepResult(2, 'Isi barang dan harga', 'Isi barang', 'A-PRJ-13', 'items', ['stage' => 'items']);
        }
        if ($s->quotation === null && ! $s->hasClientOrder) {
            return new NextStepResult(3, 'Buat penawaran', 'Buat penawaran', 'A-DOC-02', 'order', ['type' => 'PNW'],
                ['label' => 'Klien langsung memesan', 'action' => 'A-PRJ-07', 'params' => []]);
        }
        if ($s->quotation === 'draft') {
            return new NextStepResult(4, 'Finalkan penawaran', 'Buka penawaran', 'A-DOC-03', 'order', ['type' => 'PNW']);
        }
        if ($s->quotation === 'final' && ! $s->hasClientOrder) {
            return new NextStepResult(5, 'Catat pesanan klien', 'Catat pesanan', 'A-PRJ-07', 'order');
        }
        if (! $s->serviceOnly) {
            if ($s->draftDelivery) {
                if ($s->shortItem !== null) {
                    return new NextStepResult(6, 'Stok kurang: '.$s->shortItem, 'Terima barang',
                        $s->purchaseWaiting ? 'A-PUR-04' : 'S-45', 'deliveries');
                }

                return new NextStepResult(6, 'Finalkan Surat Jalan', 'Buka Surat Jalan', 'A-DOC-03', 'deliveries', ['type' => 'SJ']);
            }
            if ($s->remaining !== null) {
                $r = $s->remaining;

                return new NextStepResult(7, sprintf('Kirim sisa %s %s %s', Quantity::format($r['quantity']), $r['unit'], $r['name']),
                    'Buat Surat Jalan', 'A-DLV-01', 'deliveries');
            }
            if ($s->sentNotReceived) {
                return new NextStepResult(8, 'Konfirmasi penerimaan barang', 'Konfirmasi diterima', 'A-DLV-04', 'deliveries');
            }
        }
        if ($s->needsInvoice) {
            return new NextStepResult(9, 'Buat tagihan', 'Buat tagihan', 'A-INV-01', 'billing');
        }
        if ($s->draftInvoice) {
            return new NextStepResult(10, 'Finalkan invoice', 'Buka invoice', 'A-DOC-03', 'billing', ['type' => 'INV']);
        }
        if ($s->packMissing > 0) {
            return new NextStepResult(11, "Lengkapi paket dokumen ({$s->packMissing})", 'Buka dokumen proyek', 'A-DOC-01', 'documents');
        }
        if ($s->finalNotBilled) {
            return new NextStepResult(12, 'Tandai sudah ditagihkan', 'Tandai sudah ditagihkan', 'A-INV-04', 'billing');
        }
        if ($s->unsettled) {
            $text = $s->overdueDays > 0 ? "Catat pembayaran, terlambat {$s->overdueDays} hari" : 'Catat pembayaran';

            return new NextStepResult(13, $text, 'Catat pembayaran', 'A-PAY-01', 'billing');
        }
        if ($s->overpaid) {
            return new NextStepResult(14, 'Periksa lebih bayar', 'Buka tagihan', 'A-PRJ-13', 'billing', ['stage' => 'billing']);
        }
        if ($s->checksPass) {
            return new NextStepResult(15, 'Selesaikan proyek', 'Selesaikan proyek', 'A-PRJ-09', 'completion');
        }

        return new NextStepResult(16, 'Lihat cek yang belum terpenuhi', 'Buka tahap Selesai', 'A-PRJ-13', 'completion', ['stage' => 'completion']);
    }
}

<?php

namespace App\Domain\Documents;

use App\Domain\Numbering\DocumentNumber;
use InvalidArgumentException;

/**
 * The document catalog (docs/09-DOCUMENTS.md §1): label, printed title, number code, source and template version.
 * Only types with a snapshot builder can be created.
 */
final readonly class DocumentType
{
    /** @var array<string, array{label: string, title: string, source: string, template: int, letter: bool}> */
    private const CATALOG = [
        'PNW' => ['label' => 'Penawaran', 'title' => 'Surat Penawaran Harga', 'source' => 'project', 'template' => 1, 'letter' => true],
        'SJ' => ['label' => 'Surat Jalan', 'title' => 'Surat Jalan', 'source' => 'delivery', 'template' => 1, 'letter' => false],
        'BAST' => ['label' => 'BAST', 'title' => 'Berita Acara Serah Terima', 'source' => 'project', 'template' => 1, 'letter' => false],
        'BAPB' => ['label' => 'BAPB', 'title' => 'Berita Acara Pemeriksaan Barang', 'source' => 'project', 'template' => 1, 'letter' => false],
        'INV' => ['label' => 'Invoice', 'title' => 'Invoice', 'source' => 'invoice', 'template' => 1, 'letter' => true],
        'NOTA' => ['label' => 'Nota', 'title' => 'Nota', 'source' => 'invoice', 'template' => 1, 'letter' => false],
        'KW' => ['label' => 'Kuitansi', 'title' => 'Kuitansi', 'source' => 'invoice', 'template' => 1, 'letter' => false],
        'KWP' => ['label' => 'Kuitansi Pembayaran', 'title' => 'Kuitansi Pembayaran', 'source' => 'payment', 'template' => 1, 'letter' => false],
        'LKW' => ['label' => 'Lampiran Kuitansi', 'title' => 'Lampiran Kuitansi', 'source' => 'kuitansi', 'template' => 1, 'letter' => false],
        'SPP' => ['label' => 'Surat Permintaan Pembayaran', 'title' => 'Surat Permintaan Pembayaran', 'source' => 'invoice', 'template' => 1, 'letter' => true],
        'PO' => ['label' => 'PO', 'title' => 'Purchase Order', 'source' => 'purchase', 'template' => 1, 'letter' => true],
    ];

    /** Types whose snapshot builder exists (S6: the Penawaran; S7: the PO; S9: the Surat Jalan; S10: BAST and BAPB; S11: the invoice documents; JOGJA-GAP-021: the Kuitansi Pembayaran). */
    public const BUILT = ['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'NOTA', 'KW', 'KWP', 'LKW', 'SPP', 'PO'];

    private function __construct(
        public string $code,
        public string $label,
        public string $title,
        public string $source,
        public int $templateVersion,
        public string $numberCode,
    ) {}

    public static function of(string $code): self
    {
        $entry = self::CATALOG[$code] ?? throw new InvalidArgumentException("Unknown document type {$code}.");

        return new self($code, $entry['label'], $entry['title'], $entry['source'], $entry['template'],
            DocumentNumber::CODES[$code] ?? DocumentNumber::CODES['KW']);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::CATALOG);
    }

    public function isBuilt(): bool
    {
        return in_array($this->code, self::BUILT, true);
    }

    public function builder(): SnapshotBuilder
    {
        $builder = match ($this->code) {
            'PNW' => new QuotationSnapshot,
            'SJ' => new DeliveryNoteSnapshot,
            'BAST', 'BAPB' => new JointRecordSnapshot($this->code),
            'PO' => new PurchaseOrderSnapshot,
            'INV', 'NOTA' => new InvoiceSnapshot,
            'KW' => new ReceiptSnapshot,
            'KWP' => new PaymentReceiptSnapshot,
            'LKW' => new ReceiptAnnexSnapshot,
            'SPP' => new PaymentRequestSnapshot,
            default => throw new InvalidArgumentException("No snapshot builder for {$this->code} yet."),
        };

        return $this->code === 'LKW' ? $builder : new ProfiledSnapshot($builder);
    }
}

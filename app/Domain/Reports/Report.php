<?php

namespace App\Domain\Reports;

/**
 * A report as the screen shows it and the export writes it: a title, the filters it was made with, the headline figures
 * (each naming which financial figure of 01-PRODUCT §6 it is), its sections and the notes a reader needs.
 */
final readonly class Report
{
    /**
     * @param  list<string>  $filters  the filters in words (`Per 10-06-2026`, `C001`), shown under the title and on the summary sheet
     * @param  list<array{key: string, label: string, value: int, type: string}>  $summary
     * @param  list<Section>  $sections
     * @param  list<string>  $notes
     * @param  string  $fileSuffix  the date or period in the name of the downloaded file
     */
    public function __construct(
        public ReportKind $kind,
        public string $title,
        public array $filters,
        public array $summary,
        public array $sections,
        public array $notes,
        public string $fileSuffix,
    ) {}

    /** `laporan-piutang-2026-06-10.xlsx`: what the file holds and for which date or period. */
    public function fileName(): string
    {
        return 'laporan-'.$this->kind->fileSlug().'-'.$this->fileSuffix.'.xlsx';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->kind->value,
            'title' => $this->title,
            'subtitle' => implode(' · ', $this->filters),
            'summary' => $this->summary,
            'sections' => array_map(fn (Section $s) => $s->toArray(), $this->sections),
            'notes' => $this->notes,
            'file_name' => $this->fileName(),
        ];
    }
}

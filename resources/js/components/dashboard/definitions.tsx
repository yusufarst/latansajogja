import { ChevronDown } from 'lucide-react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';

const DEFINITIONS: { name: string; text: string }[] = [
    {
        name: 'Proyek berjalan',
        text: 'Proyek berstatus Berjalan per hari ini. Nilai proyek adalah jumlah barang dan jasa di proyek itu menurut mode pajaknya. Pembanding: posisi pada awal periode.',
    },
    {
        name: 'Nilai ditagih',
        text: 'Total invoice dan nota final yang tidak dibatalkan, dihitung pada tanggal terbit pertamanya; revisi tidak menambah. Pembanding: rentang hari yang sama pada periode sebelumnya.',
    },
    {
        name: 'Uang masuk',
        text: 'Uang yang benar-benar diterima dari pembayaran yang masih berlaku, menurut tanggal terima. Potongan tidak ikut dihitung. Pembanding: rentang hari yang sama pada periode sebelumnya.',
    },
    {
        name: 'Piutang',
        text: 'Total tagihan yang sudah ditagihkan dikurangi uang dan potongan yang sudah diterima, per hari ini. Terlambat adalah bagian yang sudah lewat jatuh tempo. Pembanding: posisi pada awal periode.',
    },
    {
        name: 'Belum ditagihkan',
        text: 'Invoice final yang belum ditandai sudah ditagihkan. Bukan bagian dari Piutang; ada di Perlu perhatian dan di daftar Tagihan.',
    },
];

/** *Definisi angka*: what each figure of the strip counts and what it is compared with (docs/04-UI-UX.md §8.2). */
export function Definitions() {
    return (
        <Collapsible className="rounded-lg border border-border" data-test="definitions">
            <CollapsibleTrigger className="group flex min-h-11 w-full items-center justify-between gap-2 rounded-lg px-4 text-left text-sm font-medium outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
                Definisi angka
                <ChevronDown
                    className="size-4 transition-transform group-data-[state=open]:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <dl className="grid gap-3 border-t border-border p-4 text-sm">
                    {DEFINITIONS.map((item) => (
                        <div key={item.name} className="grid gap-0.5">
                            <dt className="font-medium">{item.name}</dt>
                            <dd className="text-muted-foreground">{item.text}</dd>
                        </div>
                    ))}
                </dl>
            </CollapsibleContent>
        </Collapsible>
    );
}

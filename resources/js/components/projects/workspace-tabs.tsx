import { SectionTabs } from '@/components/native/section-tabs';
import type { Section } from '@/components/native/section-tabs';
import type { ProjectShowProps } from '@/types/project';

/** A project owns one set of sections. Additional data stages retain their actual server destinations. */
export function WorkspaceTabs({
    rail,
    links,
    current,
}: Pick<ProjectShowProps, 'rail' | 'links'> & { current?: string }) {
    const targets = new Map([...links, ...rail].map((item) => [item.key, item]));
    const inData = ['items', 'order', 'completion'].includes(current ?? '');
    const section = (key: string, label: string, active = key === current): Section[] => {
        const target = targets.get(key === 'uploads' ? 'documents' : key);
        if (!target?.href) return [];
        const href = target.href + (key === 'uploads' ? '?section=uploads' : '');
        return [
            {
                label,
                key,
                active,
                href,
                test: 'project-tab-' + key,
                action: key === 'activity' ? 'A-PRJ-16' : 'A-PRJ-13',
            },
        ];
    };
    const main = [
        ...section('documents', 'Dokumen'),
        ...section('items', 'Data proyek', inData),
        ...section('uploads', 'Berkas masuk'),
        ...section('deliveries', 'Pengiriman'),
        ...section('billing', 'Tagihan & pembayaran'),
        ...section('costs', 'Biaya & pembelian'),
        ...section('activity', 'Riwayat'),
    ];
    const data = [
        ...section('items', 'Barang & harga').map((t) => ({ ...t, test: 'project-tab-items-detail' })),
        ...section('order', 'Pesanan klien'),
        ...section('completion', 'Penyelesaian'),
    ];
    return (
        <>
            <div className="pj-t">
                <SectionTabs title="Bagian proyek" items={main} />
            </div>
            {inData && (
                <div className="project-source-tabs">
                    <SectionTabs title="Data proyek" items={data} extra="native-data-tabs" />
                </div>
            )}
        </>
    );
}

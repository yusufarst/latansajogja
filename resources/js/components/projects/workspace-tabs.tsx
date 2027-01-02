import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { ProjectShowProps } from '@/types/project';

type Target = { key: string; href: string | null; label: string; count?: number | null };

/** The destinations are supplied by the existing stage and permission contracts. */
export function WorkspaceTabs({
    rail,
    links,
    current,
}: Pick<ProjectShowProps, 'rail' | 'links'> & { current?: string }) {
    const header = useRef<HTMLDivElement>(null);
    // Scroll only the tab strip. Changing the active stage must not move the whole document.
    useEffect(() => {
        const strips = header.current?.querySelectorAll<HTMLElement>('nav.tabs');
        strips?.forEach((strip) => {
            const active = strip.querySelector<HTMLElement>('[aria-current="page"]');
            if (!active || strip.scrollWidth <= strip.clientWidth) return;
            const tab = active.getBoundingClientRect();
            const bounds = strip.getBoundingClientRect();
            if (tab.left < bounds.left || tab.right > bounds.right) {
                strip.scrollLeft += tab.left - bounds.left - (bounds.width - tab.width) / 2;
            }
        });
    }, [current]);
    const targets = new Map<string, Target>([...links, ...rail].map((item) => [item.key, item]));
    const data = ['items', 'order', 'completion'];
    const inData = data.includes(current ?? '');
    const section = (key: string, label?: string, active = key === current) => {
        const target = targets.get(key);
        if (!target?.href) return null;
        return (
            <Link
                key={key}
                href={target.href}
                data-action={key === 'activity' ? 'A-PRJ-16' : 'A-PRJ-13'}
                data-test={'project-tab-' + key}
                aria-current={active ? 'page' : undefined}
            >
                {label ?? target.label}
                {target.count != null && <span className="cnt">{target.count}</span>}
            </Link>
        );
    };
    return (
        <div ref={header} className="pj-t">
            <div className="tabr">
                <nav className="tabs overflow-x-auto" aria-label="Bagian proyek">
                    {section('documents', 'Dokumen')}
                    {section('items', 'Data proyek', inData)}
                    {section('deliveries')}
                    {section('billing', 'Tagihan & pembayaran')}
                    {section('costs', 'Biaya & pembelian')}
                    {section('activity')}
                </nav>
            </div>
            {inData && (
                <div className="tabr">
                    <nav className="tabs native-data-tabs overflow-x-auto" aria-label="Data proyek">
                        {data.map((key) => section(key, key === 'completion' ? 'Penyelesaian' : undefined))}
                    </nav>
                </div>
            )}
        </div>
    );
}

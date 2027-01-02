import { Link } from '@inertiajs/react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Icon } from '@/components/native/icon';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type Section = {
    key: string;
    label: string;
    href: string;
    active: boolean;
    count?: number;
    test?: string;
    action?: string;
};

/** Same overflow behavior for every section strip. Center only the strip, never its parent page. */
export function SectionTabs({
    title,
    items,
    extra = '',
    test,
}: {
    title: string;
    items: Section[];
    extra?: string;
    test?: string;
}) {
    const strip = useRef<HTMLElement>(null);
    const [more, setMore] = useState(false);
    const chosen = items.find((i) => i.active)?.key;
    const reveal = (node: HTMLElement | null) => {
        const el = strip.current;
        if (!el || !node || el.scrollWidth <= el.clientWidth) return;
        const outer = el.getBoundingClientRect(),
            box = node.getBoundingClientRect();
        if (box.left < outer.left || box.right > outer.right)
            el.scrollLeft += box.left - outer.left - (outer.width - box.width) / 2;
    };
    useLayoutEffect(() => {
        const el = strip.current;
        if (!el) return;
        const layout = () => {
            const parent = el.parentElement;
            if (!parent) return;
            const extent = Array.from(el.children).reduce((n, e) => n + e.getBoundingClientRect().width, 0);
            const spacing = (parseFloat(getComputedStyle(el).columnGap) || 0) * Math.max(el.children.length - 1, 0);
            setMore(extent + spacing > parent.clientWidth + 1);
            reveal(el.querySelector('[aria-current=page]'));
        };
        const observer = new ResizeObserver(layout);
        observer.observe(el);
        for (const e of el.children) observer.observe(e);
        layout();
        return () => observer.disconnect();
    }, [chosen, items.length]);
    const label = 'Semua ' + title.charAt(0).toLowerCase() + title.slice(1);
    return (
        <div className="tabr" data-live-over={more ? '' : undefined}>
            <nav ref={strip} aria-label={title} className={'tabs overflow-x-auto ' + extra} data-test={test}>
                {items.map((item) => (
                    <Link
                        key={item.key}
                        href={item.href}
                        data-action={item.action}
                        data-test={item.test}
                        onFocus={(e) => reveal(e.currentTarget)}
                        aria-current={item.active ? 'page' : undefined}
                    >
                        {item.label}
                        {!!item.count && <span className="cnt">{item.count}</span>}
                    </Link>
                ))}
            </nav>
            {more && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button type="button" className="ib tabs-all" aria-label={label} title={label}>
                            <Icon name="chev-down" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" collisionPadding={12}>
                        {items.map((item) => (
                            <DropdownMenuItem key={item.key} asChild>
                                <Link href={item.href} aria-current={item.active ? 'page' : undefined}>
                                    {item.label}
                                    {item.active && <Icon name="check" small />}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </div>
    );
}

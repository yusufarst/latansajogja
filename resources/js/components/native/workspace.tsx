import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/native/icon';
import type { ReactNode } from 'react';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { AttentionLine } from '@/types/dashboard';

type Slot = ReactNode;

type Properties = {
    sidebar: Slot;
    rail: boolean;
    home: boolean;
    title: string;
    mobileBar: Slot;
    search?: Slot;
    actions?: Slot;
    project?: Slot;
    panel?: Slot;
    editor?: boolean;
    below?: Slot;
    banner?: Slot;
    mainId: string;
    children: Slot;
    bottomClearance?: boolean;
};

/**
 * The approved Workspace layout. Navigation, overlays, keyboard handling and data stay with
 * their Inertia hosts. A page without a notification source does not render a simulated bell.
 */
export function Workspace(p: Properties) {
    const contextual = Boolean(p.project);
    return (
        <div className={'shell' + (p.rail ? ' rail' : '')}>
            {p.sidebar}
            <div className={'pgw' + (p.panel ? ' pgw-kartu' : '')}>
                {p.mobileBar}
                {p.banner}
                {(p.home || contextual || p.actions || (!p.mobileBar && !p.editor)) && (
                    <header
                        className={
                            'top workspace-top' +
                            (contextual ? ' workspace-context' : '') +
                            (p.home ? ' finds' : contextual ? '' : ' bare')
                        }
                    >
                        <div className="top-l">
                            {p.project ?? (p.home ? <h1 className="h clip">{p.title}</h1> : null)}
                        </div>
                        {p.home && p.search}
                        <div className="top-r">
                            {p.actions}
                            <NativeAttention />
                        </div>
                    </header>
                )}
                <main
                    data-native-home={p.home || undefined}
                    className={'main' + (p.editor ? ' flush' : '') + (p.bottomClearance ? ' with-bottom-bar' : '')}
                    id={p.mainId}
                    tabIndex={-1}
                >
                    {p.children}
                </main>
                {p.panel}
                {p.below}
            </div>
        </div>
    );
}

export function Brand({
    name,
    compact,
    fallback,
    toggle,
    href,
    onFollow,
}: {
    name: string;
    compact: boolean;
    fallback: Slot;
    toggle?: Slot;
    href?: string;
    onFollow?: () => void;
}) {
    const mark =
        typeof document === 'undefined'
            ? undefined
            : document.querySelector<HTMLMetaElement>('meta[name="latansa-mark"]')?.content;
    const identity = (
        <>
            {mark ? <img src={mark} alt="" width={30} height={31} /> : fallback}
            {!compact && <b>{name}</b>}
        </>
    );
    return (
        <div className="brand mark">
            {(!compact || !toggle) &&
                (href ? (
                    <Link href={href} className="brand-home" aria-label={compact ? name : undefined} onClick={onFollow}>
                        {identity}
                    </Link>
                ) : (
                    identity
                ))}
            {toggle}
        </div>
    );
}

export function NativeHeader({
    title,
    back,
    context,
    actions,
    tabs,
    className = '',
}: {
    title: string;
    back?: Slot;
    context?: Slot;
    actions?: Slot;
    tabs?: Slot;
    className?: string;
}) {
    return (
        <header className={'ph ' + (tabs ? 'has-tabs ' : '') + className}>
            <div className="ph-t">
                <div className="ph-l">
                    {back}
                    <div className="ph-g">
                        <div className="ph-n">
                            <h1 className="clip" title={title}>
                                {title}
                            </h1>
                        </div>
                        {context && <div className="ph-c">{context}</div>}
                    </div>
                </div>
                {actions && <div className="row-w">{actions}</div>}
            </div>
            {tabs}
        </header>
    );
}

/** The shared compact list surface keeps controls, rows and paging together. */
export function NativeRegister({ children }: { children: ReactNode }) {
    return <section className="card native-register">{children}</section>;
}

/** This is the server-provided dashboard attention list. No unread state is inferred. */
export function NativeAttention() {
    const { props } = usePage<{
        attention?: AttentionLine[];
        homePanel?: { queue: { groups: { count: number; key: string; label: string }[] } };
    }>();
    const entries =
        props.attention ??
        props.homePanel?.queue.groups
            .filter((g) => g.count > 0)
            .map((g) => ({ key: g.key, text: g.label + ' (' + g.count + ')', href: '/dashboard?tab=tasks' })) ??
        [];
    if (!props.attention && !props.homePanel)
        return (
            <Link
                className="ib native-attention"
                href="/dashboard?tab=tasks"
                title="Tugas saya"
                aria-label="Tugas saya"
            >
                <Icon name="bell" />
            </Link>
        );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="ib native-attention"
                    title="Perlu perhatian"
                    aria-label={`Perlu perhatian, ${entries.length}`}
                >
                    <Icon name="bell" />
                    {entries.length > 0 && (
                        <span className="native-count" aria-hidden="true">
                            {entries.length}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" sideOffset={6} collisionPadding={12} className="native-notices">
                <DropdownMenuLabel className="pop-h ntf-h">Perlu perhatian</DropdownMenuLabel>
                <div className="pop-b ntf-b">
                    <ul className="ntf" role="none">
                        {entries.length === 0 && (
                            <li role="none">
                                <span>Tidak ada yang perlu perhatian saat ini.</span>
                            </li>
                        )}
                        {entries.map((line) => (
                            <li key={line.key} role="none">
                                {line.href ? (
                                    <DropdownMenuItem asChild>
                                        <Link href={line.href}>
                                            <span className="grow">{line.text}</span>
                                            <Icon name="chev-right" />
                                        </Link>
                                    </DropdownMenuItem>
                                ) : (
                                    <span className="grow">{line.text}</span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

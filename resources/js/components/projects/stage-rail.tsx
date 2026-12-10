import { Link, router } from '@inertiajs/react';
import { ChevronRight, Circle, CircleCheck, CircleDot } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { ProjectLink, RailItem } from '@/types/project';

/** Status is a symbol plus text, never colour alone (§8.4): ✓ selesai, ▸ berjalan, ○ belum, drawn as Lucide icons. */
const STATE: Record<RailItem['state'], { icon: LucideIcon; text: string; tone: string }> = {
    done: { icon: CircleCheck, text: 'Selesai', tone: 'text-primary' },
    current: { icon: CircleDot, text: 'Berjalan', tone: 'text-primary' },
    todo: { icon: Circle, text: 'Belum', tone: 'text-muted-foreground' },
};

function StateIcon({ state, className }: { state: RailItem['state']; className?: string }) {
    const { icon: Icon, tone } = STATE[state];

    return <Icon className={cn('size-4 shrink-0', tone, className)} aria-hidden="true" />;
}

/** The stage on view: the one the URL names, otherwise the current stage (the one holding the next step). */
export function viewedKey(rail: RailItem[], stage: string | null): string | undefined {
    return stage ?? rail.find((item) => item.state === 'current')?.key;
}

/**
 * The stage rail from 1024 px: a navigation list (`aria-current="step"` on the stage on view). Only stages that apply
 * are listed; a stage whose page does not exist yet is shown without a link.
 */
export function StageRail({ rail, viewing }: { rail: RailItem[]; viewing: string | undefined }) {
    return (
        <nav aria-label="Alur proyek" data-test="stage-rail">
            <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">Alur</p>
            <ol className="grid gap-0.5">
                {rail.map((item) => {
                    const state = STATE[item.state];
                    const on = item.key === viewing;
                    const body = (
                        <>
                            <StateIcon state={item.state} className="mt-0.5" />
                            <span className="grid min-w-0">
                                <span className="font-medium break-words">{item.label}</span>
                                <span className="text-xs text-muted-foreground">
                                    {state.text}
                                    {item.meta ? ` · ${item.meta}` : ''}
                                </span>
                            </span>
                        </>
                    );
                    const box = cn(
                        'flex min-h-11 items-start gap-2 rounded-md border-l-2 py-2 pr-2 pl-2 text-sm',
                        on ? 'border-primary bg-secondary' : 'border-transparent',
                    );

                    return (
                        <li key={item.key} data-test={`stage-${item.key}`} data-state={item.state}>
                            {item.href ? (
                                <Link
                                    href={item.href}
                                    aria-current={on ? 'step' : undefined}
                                    className={cn(
                                        box,
                                        'outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                    )}
                                >
                                    {body}
                                </Link>
                            ) : (
                                <div
                                    aria-current={on ? 'step' : undefined}
                                    className={cn(box, 'text-muted-foreground')}
                                >
                                    {body}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

/**
 * Below 1024 px the rail becomes the *Tahap* selector (§10): one control, the same stages and states. While a page
 * beside the stages is open (*Dokumen proyek*, *Biaya & Pembelian*, *Riwayat*), `page` names it, so the control shows
 * where the user is instead of the *Pilih tahap* placeholder; that entry is listed but not selectable.
 */
export function StageSelect({
    rail,
    viewing,
    page,
}: {
    rail: RailItem[];
    viewing: string | undefined;
    page?: { key: string; label: string };
}) {
    const index = rail.findIndex((item) => item.key === viewing);
    const position = Math.max(0, index) + 1;
    const value = viewing !== undefined && index >= 0 ? viewing : page?.key;

    return (
        <div className="grid content-start gap-2 lg:hidden" data-test="stage-select">
            <Label htmlFor="project-stage">Tahap</Label>
            <Select
                value={value}
                onValueChange={(key) => {
                    const target = rail.find((item) => item.key === key);
                    if (target?.href && key !== viewing) {
                        router.visit(target.href);
                    }
                }}
            >
                <SelectTrigger
                    id="project-stage"
                    className="w-full data-[size=default]:h-11 md:data-[size=default]:h-9"
                >
                    <SelectValue placeholder="Pilih tahap" />
                </SelectTrigger>
                <SelectContent>
                    {rail.map((item) => (
                        <SelectItem key={item.key} value={item.key} disabled={!item.href && item.key !== viewing}>
                            <StateIcon state={item.state} />
                            {item.label} · {STATE[item.state].text}
                        </SelectItem>
                    ))}
                    {page && (
                        <SelectItem value={page.key} disabled>
                            {page.label}
                        </SelectItem>
                    )}
                </SelectContent>
            </Select>
            {page === undefined && (
                <p className="sr-only">
                    Tahap {position} dari {rail.length}
                </p>
            )}
        </div>
    );
}

/**
 * Pages of the project beside its stages (docs/04-UI-UX.md §8.4): *Dokumen proyek* with its count, and *Biaya & Pembelian* only with `purchases.manage`.
 * One list, placed under the rail from 1024 px (after a divider) and under the *Tahap* selector below it.
 */
export function ProjectLinks({ links }: { links: ProjectLink[] }) {
    if (links.length === 0) {
        return null;
    }

    return (
        <nav aria-label="Halaman proyek" data-test="project-links" className="lg:border-t lg:border-border lg:pt-3">
            <ul className="grid gap-0.5">
                {links.map((link) => (
                    <li key={link.key}>
                        <Link
                            href={link.href}
                            aria-current={link.current ? 'page' : undefined}
                            data-test={`project-link-${link.key}`}
                            className={cn(
                                'flex min-h-11 items-center justify-between gap-2 rounded-md border-l-2 py-2 pr-2 pl-2 text-sm font-medium outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                link.current ? 'border-primary bg-secondary' : 'border-transparent',
                            )}
                        >
                            <span className="min-w-0 break-words">
                                {link.label}
                                {link.count !== null && (
                                    <span className="font-normal text-muted-foreground" data-test="project-link-count">
                                        {' '}
                                        ({link.count})
                                    </span>
                                )}
                            </span>
                            <ChevronRight
                                className="size-4 shrink-0 text-muted-foreground lg:hidden"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

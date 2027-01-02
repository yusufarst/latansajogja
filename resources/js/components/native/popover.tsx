import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from './icon';

/** Top-layer anchored information, clamped to the same 16 px gutter as the native menu. */
export function InfoPopover({
    label,
    test,
    children,
    width = 350,
    triggerClass = '',
}: {
    label: string;
    test: string;
    children: ReactNode;
    width?: number;
    triggerClass?: string;
}) {
    const button = useRef<HTMLButtonElement>(null);
    const pane = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const id = useId();
    useEffect(() => {
        const pop = pane.current,
            tr = button.current;
        if (!tr || !pop) return;
        const place = () => {
            if (!pop.matches(':popover-open')) return;
            const a = tr.getBoundingClientRect(),
                r = pop.getBoundingClientRect(),
                gap = 6,
                pad = 16;
            if (innerWidth <= 640) {
                pop.style.left = '0';
                pop.style.top = 'auto';
                pop.style.bottom = '0';
                return;
            }
            const y =
                innerHeight - a.bottom < r.height + pad + gap && a.top > innerHeight - a.bottom
                    ? a.top - gap - r.height
                    : a.bottom + gap;
            pop.style.left = Math.round(Math.max(pad, Math.min(innerWidth - r.width - pad, a.right - r.width))) + 'px';
            pop.style.top = Math.round(Math.max(pad, Math.min(innerHeight - r.height - pad, y))) + 'px';
            pop.style.bottom = 'auto';
        };
        const handle = () => {
            const visible = pop.matches(':popover-open');
            setOpen(visible);
            if (visible) {
                place();
                pop.focus({ preventScroll: true });
            } else if (document.activeElement === document.body) tr.focus({ preventScroll: true });
        };
        pop.addEventListener('toggle', handle);
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);
        return () => {
            pop.removeEventListener('toggle', handle);
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, []);
    return (
        <>
            <button
                className={'ib ' + triggerClass}
                type="button"
                ref={button}
                popoverTarget={id}
                aria-controls={id}
                aria-label={label}
                title={label}
                aria-haspopup="dialog"
                aria-expanded={open}
                data-test={test + '-open'}
            >
                <Icon name="info" />
            </button>
            <div
                ref={pane}
                id={id}
                role="dialog"
                aria-label={label}
                popover="auto"
                className="pop s26-info"
                tabIndex={-1}
                data-test={test}
                style={{ width: `min(${width}px, 100vw)` }}
            >
                <div className="pop-h">
                    <h2>{label}</h2>
                    <button
                        type="button"
                        className="ib"
                        aria-label="Tutup"
                        popoverTarget={id}
                        popoverTargetAction="hide"
                    >
                        <Icon name="x" />
                    </button>
                </div>
                <div className="pop-b">{children}</div>
            </div>
        </>
    );
}

import { useLayoutEffect, useRef } from 'react';
import type { RefObject } from 'react';

/** Remembers the element that has the focus when the overlay it sits in opens. */
function FocusOrigin({ openerRef }: { openerRef: RefObject<HTMLElement | null> }) {
    useLayoutEffect(() => {
        openerRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    }, [openerRef]);

    return null;
}

/**
 * An overlay gives the focus back to where it came from (docs/04 §13). Radix does this only for a `Trigger`; the dialogs
 * and sheets here are mostly opened by state (a shortcut, the menu, a button elsewhere), so the focus would be lost to the
 * page body. `remember` is placed first in the overlay's content, so it sees the focus before a field with `autoFocus`
 * takes it; on close the focus goes back to that element, but only when it is lost (a visit that moved the focus to the
 * new page's content is not undone).
 */
export function useRestoreFocus(onCloseAutoFocus?: (event: Event) => void) {
    const opener = useRef<HTMLElement | null>(null);

    return {
        remember: <FocusOrigin openerRef={opener} />,
        onCloseAutoFocus: (event: Event) => {
            onCloseAutoFocus?.(event);
            const back = opener.current;
            opener.current = null;
            const lost = document.activeElement === null || document.activeElement === document.body;
            if (!event.defaultPrevented && lost && back !== null && back !== document.body && back.isConnected) {
                event.preventDefault();
                back.focus();
            }
        },
    };
}

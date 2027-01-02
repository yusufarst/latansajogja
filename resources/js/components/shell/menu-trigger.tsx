import { List } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { useSidebar } from '@/components/ui/sidebar';

export function DrawerTrigger() {
    const { openMobile, setOpenMobile } = useSidebar();
    const ref = useRef<HTMLButtonElement>(null);
    const wasOpen = useRef(false);
    useEffect(() => {
        if (wasOpen.current && !openMobile) {
            const trigger = ref.current;
            const frame = window.requestAnimationFrame(() => {
                if (
                    document.activeElement === document.body &&
                    !document.querySelector('[role="dialog"][data-state="open"]')
                )
                    trigger?.focus({ preventScroll: true });
            });
            wasOpen.current = false;
            return () => window.cancelAnimationFrame(frame);
        }
        wasOpen.current = openMobile;
    }, [openMobile]);
    return (
        <button
            type="button"
            ref={ref}
            className="ib burger"
            aria-label="Buka menu"
            aria-expanded={openMobile}
            aria-haspopup="dialog"
            data-test="open-menu"
            onClick={() => setOpenMobile(true)}
        >
            <List className="i" aria-hidden />
        </button>
    );
}

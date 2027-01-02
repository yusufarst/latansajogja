import { useEffect, useState } from 'react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';

// Native tell() keeps notifications clear of sticky document, form and transaction controls.
const OBSTRUCTIONS = [
    '[data-action-bar]',
    '[data-bottom-nav]',
    '.doc-bb',
    '.v3-actions',
    '.dlg-f',
    '.stp-f',
    '[data-test="document-bar"]',
    '[data-test="save-bar"]',
    '[data-slot="dialog-footer"]',
    '[data-v3-dock]',
    '.sticky.bottom-0',
    '.fixed.bottom-0',
].join(',');

/**
 * Height of whatever is pinned to the bottom edge (a sticky action bar or editor footer), so a
 * toast rises above it and never covers the primary action (COMMON-STANDARD 1.4.1 §5.4).
 */
function useBottomObstruction(): number {
    const [height, setHeight] = useState(0);

    useEffect(() => {
        const measure = () => {
            let h = 0;
            for (const el of document.querySelectorAll<HTMLElement>(OBSTRUCTIONS)) {
                const r = el.getBoundingClientRect();
                if (
                    r.width &&
                    r.height &&
                    r.top > window.innerHeight * 0.55 &&
                    r.top < window.innerHeight &&
                    r.bottom >= window.innerHeight - 80
                )
                    h = Math.max(h, window.innerHeight - r.top);
            }
            setHeight(Math.round(h));
        };
        const resize = new ResizeObserver(measure);
        const observeAll = () => {
            resize.disconnect();
            document.querySelectorAll<HTMLElement>(OBSTRUCTIONS).forEach((el) => resize.observe(el));
            measure();
        };
        const mutations = new MutationObserver((records) => {
            if (records.some((r) => !(r.target instanceof Element && r.target.closest('[data-sonner-toaster]'))))
                observeAll();
        });
        mutations.observe(document.body, { childList: true, subtree: true });
        window.addEventListener('resize', measure);
        observeAll();
        return () => {
            resize.disconnect();
            mutations.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, []);

    return height;
}

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();
    const bottom = useBottomObstruction();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-center"
            offset={{ bottom: Math.max(16, bottom + 12) }}
            mobileOffset={{ bottom: Math.max(16, bottom + 12), left: 12, right: 12 }}
            closeButton
            duration={4000}
            toastOptions={{ closeButtonAriaLabel: 'Tutup' }}
            containerAriaLabel="Notifikasi"
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };

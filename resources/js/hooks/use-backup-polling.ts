import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/** What the polling asks the server again: status, progress and history, never the whole page. */
const POLLED = [
    'health',
    'running',
    'lastBackup',
    'packages',
    'recoveries',
    'uploads',
    'maintenance',
    'disk',
    'externalCopy',
    'offsite',
    'recipient',
    'passwordConfirmedUntil',
];

/**
 * Live status of S-76: while a backup or recovery runs, the page asks the server for its status every 2.5 s with a partial Inertia
 * reload (no extra route). While the database is swapped during a recovery the server may answer with an error for a few seconds:
 * those answers are swallowed here (no error modal) and the next poll tries again.
 */
export function useBackupPolling(active: boolean, intervalMs = 2500): void {
    const inFlight = useRef(false);

    useEffect(() => {
        if (!active) {
            return;
        }
        const swallow = (event: Event) => {
            if (inFlight.current) {
                event.preventDefault();
            }
        };
        document.addEventListener('inertia:httpException', swallow);
        document.addEventListener('inertia:networkError', swallow);
        const timer = window.setInterval(() => {
            if (inFlight.current || document.hidden) {
                return;
            }
            inFlight.current = true;
            router.reload({
                only: POLLED,
                onFinish: () => {
                    inFlight.current = false;
                },
            });
        }, intervalMs);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('inertia:httpException', swallow);
            document.removeEventListener('inertia:networkError', swallow);
        };
    }, [active, intervalMs]);
}

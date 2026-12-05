import type { ScanNotice } from '@/hooks/use-scan-notice';
import { cn } from '@/lib/utils';

const toneClass = { success: 'text-success', warning: 'text-warning', error: 'text-destructive' } as const;

/**
 * The one polite live region for scan results (docs/04-UI-UX.md §13): it stays mounted so a screen reader hears each
 * change, and shows the same text under the scan field so sound and speech never replace visible feedback (IS-09).
 */
export function ScanLive({ notice, className }: { notice: ScanNotice; className?: string }) {
    return (
        <div
            role="status"
            aria-live="polite"
            data-test="scan-live"
            data-tone={notice?.tone}
            className={cn('min-h-5 text-sm', notice && toneClass[notice.tone], className)}
        >
            {notice && <span key={notice.id}>{notice.text}</span>}
        </div>
    );
}

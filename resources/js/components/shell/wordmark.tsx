import { cn } from '@/lib/utils';

/** Text wordmark shown until the owner uploads the private logo (docs/04-UI-UX.md §11.1). */
export function Wordmark({ className }: { className?: string }) {
    return <span className={cn('font-semibold tracking-tight text-foreground', className)}>Latansa Jogja</span>;
}

/** Letter mark used in the 64 px rail: a white J on the primary colour, like the favicon. */
export function LetterMark({ className }: { className?: string }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-base font-bold text-primary-foreground',
                className,
            )}
        >
            J
        </span>
    );
}

import { useMediaQuery } from '@/hooks/use-media-query';

/**
 * docs/04-UI-UX.md §10 Lists: two-line rows below 1024 px (phones and tablets), a table with secondary columns folded
 * into a second line from 1024 px, and every column from 1280 px.
 */
export type ListLayout = 'rows' | 'table' | 'wide';

export function useListLayout(): ListLayout {
    const table = useMediaQuery('(min-width: 1024px)');
    const wide = useMediaQuery('(min-width: 1280px)');

    return wide ? 'wide' : table ? 'table' : 'rows';
}

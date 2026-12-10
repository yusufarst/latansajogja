/** The response of `GET /search` (SearchController, A-SRCH-01). */

export type SearchResult = {
    id: number;
    title: string;
    subtitle: string;
    href: string;
    /** Products only. */
    thumb_url?: string | null;
    /** Products only: how the query hit exactly (a scanned code), else null. */
    match?: 'barcode' | 'code' | null;
};

export type SearchGroup = {
    key: string;
    label: string;
    results: SearchResult[];
    more: { label: string; href: string } | null;
};

export type SearchResponse = { q: string; groups: SearchGroup[] };

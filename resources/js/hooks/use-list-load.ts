import { useAfter } from '@/hooks/use-after';
import { useLoadFailure } from '@/hooks/use-load-failure';
import { useNavigating } from '@/hooks/use-navigating';

/**
 * The loading and failed states of every list page (P-LIST, COMMON-STANDARD §5.4): while a visit is in flight the list
 * dims and says it is busy; after 300 ms the numbered skeleton takes its place (`slow`, never a flash); a network error
 * or an unexpected server answer shows *Gagal memuat data. Coba lagi.* (`failed`), and `retry` reloads the same URL.
 */
export function useListLoad(): { navigating: boolean; slow: boolean; failed: boolean; retry: () => void } {
    const navigating = useNavigating();
    const slow = useAfter(navigating);
    const { failed, retry } = useLoadFailure();

    return { navigating, slow, failed, retry };
}

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** Error code from contracts/actions.json `error_codes`, when there is one. */
    code?: string;
    /** A reversible command (a deactivation): the toast offers Batalkan for 6 s, which posts to `url` (COMMON-STANDARD §5.4). */
    undo?: { url: string; action: string; data?: Record<string, string | number | null> };
};

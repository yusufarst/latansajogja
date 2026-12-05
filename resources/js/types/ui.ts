export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** Error code from contracts/actions.json `error_codes`, when there is one. */
    code?: string;
};

import { SCAN_MESSAGES } from '@/lib/scanner';

/** The XSRF cookie Laravel sets; fetch does not add it by itself. */
export function xsrfToken(): string | null {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]+)/.exec(document.cookie);

    return match ? decodeURIComponent(match[1]) : null;
}

export type JsonResult<T> =
    | { ok: true; status: number; data: T }
    | { ok: false; status: number; message: string; errors: Record<string, string[]> };

/** Same-origin JSON call outside Inertia (scan lookups, linking a barcode, saving a count line). A network failure is status 0. */
export async function requestJson<T>(
    url: string,
    options: { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: unknown; signal?: AbortSignal } = {},
): Promise<JsonResult<T>> {
    const method = options.method ?? 'GET';
    const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        const token = xsrfToken();
        if (token) {
            headers['X-XSRF-TOKEN'] = token;
        }
    }

    let response: Response;
    try {
        response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: options.body === undefined ? undefined : JSON.stringify(options.body),
            signal: options.signal,
        });
    } catch {
        return { ok: false, status: 0, message: SCAN_MESSAGES.offline, errors: {} };
    }

    let payload: unknown;
    try {
        payload = await response.json();
    } catch {
        payload = null;
    }
    if (response.ok) {
        return { ok: true, status: response.status, data: payload as T };
    }
    const body = (payload ?? {}) as {
        message?: string;
        errors?: Record<string, string[]>;
        error?: { message?: string };
    };

    return {
        ok: false,
        status: response.status,
        message: body.error?.message ?? body.message ?? SCAN_MESSAGES.offline,
        errors: body.errors ?? {},
    };
}

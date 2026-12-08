export interface AdminFetchResult<T> {
    ok: boolean;
    status: number;
    data: T | null;
}

const getCookie = (name: string): string | null => {
    const pattern = `; ${document.cookie}`;
    const parts = pattern.split(`; ${name}=`);
    if (parts.length < 2) {
        return null;
    }

    const raw = parts.pop()?.split(';').shift() ?? '';
    return raw ? decodeURIComponent(raw) : null;
};

/**
 * Resolve CSRF headers preferring the live XSRF-TOKEN cookie (always updated after Inertia logins)
 * and falling back to the document meta tag.
 */
export const buildCsrfHeaders = (): Record<string, string> => {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const xsrfCookie = getCookie('XSRF-TOKEN');
    if (xsrfCookie) {
        headers['X-XSRF-TOKEN'] = xsrfCookie;
    }

    const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    if (metaToken) {
        headers['X-CSRF-TOKEN'] = metaToken;
    }

    return headers;
};

/**
 * Perform a same-origin fetch expecting JSON, throwing readable Indonesian messages on HTML/419/401 responses.
 */
export const adminFetchJson = async <T extends Record<string, unknown>>(
    url: string,
    options: {
        method?: string;
        json?: unknown;
        formData?: FormData;
    } = {},
): Promise<AdminFetchResult<T>> => {
    const headers = buildCsrfHeaders();
    let body: BodyInit | undefined;

    if (options.formData) {
        body = options.formData;
    } else if (options.json !== undefined) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(options.json);
    }

    const response = await fetch(url, {
        method: options.method ?? 'POST',
        credentials: 'same-origin',
        headers,
        body,
    });

    const contentType = response.headers.get('content-type') ?? '';
    if (!contentType.includes('application/json')) {
        if (response.status === 401 || response.status === 419 || response.redirected) {
            throw new Error('Sesi login atau halaman telah berakhir. Silakan muat ulang halaman (F5) lalu coba lagi.');
        }

        throw new Error(`Server mengembalikan respons non-JSON (HTTP ${response.status}). Silakan muat ulang halaman atau cek log server.`);
    }

    const data = (await response.json()) as T;

    return {
        ok: response.ok,
        status: response.status,
        data,
    };
};

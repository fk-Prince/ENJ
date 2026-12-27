export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface RequestOptions {
    headers?: Record<string, string>;
    /** Pass an AbortController signal to make the request cancellable. */
    signal?: AbortSignal;
}

/** Every failed request throws this, so callers can rely on its shape. */
export class ApiError extends Error {
    /** HTTP status, or undefined when the server could not be reached. */
    readonly status?: number;
    /** Laravel validation errors, keyed by field. */
    readonly errors: Record<string, string[]>;
    readonly data?: any;
    readonly cancelled: boolean;

    constructor(
        message: string,
        details: {
            status?: number;
            errors?: Record<string, string[]>;
            data?: any;
            cancelled?: boolean;
        } = {},
    ) {
        super(message);
        this.name = 'ApiError';
        this.status = details.status;
        this.errors = details.errors ?? {};
        this.data = details.data;
        this.cancelled = details.cancelled ?? false;
    }
}

const FORBIDDEN = 403;
const FILE_TOO_BIG = 413;
const CSRF_EXPIRED = 419;
const TOO_MANY = 429;

const isFileLike = (value: unknown): value is Blob => value instanceof Blob;

const containsFile = (value: unknown): boolean => {
    if (isFileLike(value)) return true;
    if (Array.isArray(value)) return value.some(containsFile);
    if (value && typeof value === 'object') {
        return Object.values(value).some(containsFile);
    }
    return false;
};

const flatten = (
    value: unknown,
    key: string,
    add: (key: string, value: string | Blob | null) => void,
): void => {
    if (value === undefined) return;
    if (value === null) return add(key, null);
    if (isFileLike(value)) return add(key, value);
    if (typeof value === 'boolean') return add(key, value ? '1' : '0');
    if (value instanceof Date) return add(key, value.toISOString());
    if (typeof value === 'object') {
        for (const [childKey, child] of Object.entries(value)) {
            flatten(child, key ? `${key}[${childKey}]` : childKey, add);
        }
        return;
    }
    add(key, String(value));
};

const buildQuery = (params: object): Record<string, string> => {
    const query: Record<string, string> = {};
    flatten(params, '', (key, value) => {
        if (typeof value === 'string') query[key] = value;
    });
    return query;
};

const buildFormData = (params: object): FormData => {
    const formData = new FormData();
    flatten(params, '', (key, value) => {
        formData.append(key, value ?? '');
    });
    return formData;
};

const readCookie = (cookies: string, name: string): string | null => {
    const entry = cookies
        .split('; ')
        .find((cookie) => cookie.startsWith(`${name}=`));

    return entry ? decodeURIComponent(entry.slice(name.length + 1)) : null;
};

// Browser only. Shared by all services, so simultaneous requests wait for the
// same CSRF cookie instead of each fetching their own.
let pendingCsrf: Promise<void> | null = null;

const refreshCsrf = (api: string): Promise<void> => {
    pendingCsrf ??= $fetch<void>('/sanctum/csrf-cookie', {
        baseURL: api,
        credentials: 'include',
    }).finally(() => {
        pendingCsrf = null;
    });

    return pendingCsrf;
};

const toApiError = (error: any): ApiError => {
    if (error?.name === 'AbortError' || error?.cause?.name === 'AbortError') {
        return new ApiError('Request cancelled', { cancelled: true });
    }

    const status: number | undefined = error?.response?.status;
    const data = error?.response?._data;
    const serverMessage = typeof data?.message === 'string' ? data.message : '';
    const isSqlError = /sqlstate|syntax error|pdoexception|sql:\s/i.test(serverMessage);

    let message = 'Something went wrong on our side. Please try again in a few minutes.';

    if (status === undefined) {
        message = "Can't reach the server. Please check your connection.";
    } else if (status === CSRF_EXPIRED) {
        message = 'This page was open for too long. Please refresh it and try again.';
    } else if (status === FILE_TOO_BIG) {
        message = 'This upload is too big. Try a smaller file.';
    } else if (status === TOO_MANY && !/wait/i.test(serverMessage)) {
        message = 'Too many tries. Please wait a minute and try again.';
    } else if (status === FORBIDDEN && (!serverMessage || /insufficient permissions|unauthorized/i.test(serverMessage))) {
        message = "You don't have access to this.";
    } else if (status === 404) {
        message = "This isn't here anymore. Someone may have removed it.";
    } else if (serverMessage && !isSqlError && status !== 500) {
        message = serverMessage;
    }

    return new ApiError(message, { status, errors: data?.errors, data });
};

export class BaseService {
    async request<T>(
        url: string,
        method: HttpMethod,
        params: object = {},
        options: RequestOptions = {},
    ): Promise<T> {
        const config = useRuntimeConfig();
        const { xsrfCookie } = config.public;
        const { api } = useSite();
        const internalApi = import.meta.server ? config.internalApi : '';
        const serverHeaders = import.meta.server
            ? {
                ...useRequestHeaders(['cookie']),
                referer: useRequestURL().origin,
                // Laravel puts the address it is called at in links, and the browser can't open the internal one.
                ...(internalApi
                    ? {
                        'x-forwarded-host': new URL(api).host,
                        'x-forwarded-proto': new URL(api).protocol.slice(0, -1),
                    }
                    : {}),
            }
            : {};

        const isBackendUrl =
            /^\/(?!\/)/.test(url) || url.startsWith(`${api}/`);
        const needsCsrf = method !== 'GET' && isBackendUrl;

        const readToken = () =>
            readCookie(
                import.meta.server
                    ? (serverHeaders as { cookie?: string }).cookie ?? ''
                    : document.cookie,
                xsrfCookie,
            );

        const isMultipart =
            method !== 'GET' &&
            (params instanceof FormData || containsFile(params));

        let body: object | undefined;

        if (isMultipart) {
            const formData =
                params instanceof FormData ? params : buildFormData(params);

            if (method !== 'POST') formData.set('_method', method);
            body = formData;
        } else if (method !== 'GET') {
            body = params;
        }

        const send = () => {
            const token = needsCsrf ? readToken() : null;

            return $fetch<T>(url, {
                baseURL: internalApi || api,
                method: isMultipart ? 'POST' : method,
                credentials: 'include',
                signal: options.signal,
                headers: {
                    Accept: 'application/json',
                    ...options.headers,
                    ...(isBackendUrl ? serverHeaders : {}),
                    ...(token ? { 'X-XSRF-TOKEN': token } : {}),
                },
                ...(method === 'GET' ? { query: buildQuery(params) } : { body }),
            }) as Promise<T>;
        };

        try {
            if (needsCsrf && import.meta.client && !readToken()) {
                await refreshCsrf(api);
            }

            try {
                return await send();
            } catch (error: any) {
                const isExpired = error?.response?.status === CSRF_EXPIRED;
                if (!isExpired || !needsCsrf || import.meta.server) throw error;

                await refreshCsrf(api);
                return await send();
            }
        } catch (error) {
            const apiError = toApiError(error);

            throw apiError;
        }
    }
}

export default BaseService;

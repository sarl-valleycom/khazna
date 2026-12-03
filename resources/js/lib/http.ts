export class HttpError extends Error {
    constructor(
        public status: number,
        message: string,
        /** The whole JSON answer, for endpoints that say more than a message (a code, a link). */
        public data: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * POST with the session and CSRF token and read a JSON answer. For the few
 * endpoints that return data instead of an Inertia page. A validation or
 * authorization failure becomes an HttpError carrying the server's message.
 */
export async function postJson<T>(url: string, payload?: unknown): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        body: payload === undefined ? undefined : JSON.stringify(payload),
        headers: {
            Accept: 'application/json',
            ...(payload === undefined
                ? {}
                : { 'Content-Type': 'application/json' }),
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
    });

    const body = (await response.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
    };

    if (!response.ok) {
        const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;

        throw new HttpError(
            response.status,
            first ?? body.message ?? 'Something went wrong. Please try again.',
            body as Record<string, unknown>,
        );
    }

    return body as T;
}

/** GET a JSON answer with the session (timeline pages, search, past periods). */
export async function getJson<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        const body = (await response.json().catch(() => ({}))) as {
            message?: string;
        };

        throw new HttpError(
            response.status,
            body.message ?? 'Something went wrong. Try again.',
        );
    }

    return (await response.json()) as T;
}

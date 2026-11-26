/**
 * Small JSON client for the board's live endpoints (card moves, locks...).
 *
 * Page navigation goes through Inertia; these calls do not, because they must
 * not re-render the page. The CSRF token is read from Laravel's XSRF-TOKEN
 * cookie (not a meta tag) so it stays valid after the session is regenerated.
 */
export class HttpError extends Error {
    constructor(status, message) {
        super(message);
        this.status = status;
    }
}

function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export async function request(method, url, body) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
    };

    const socketId = window.Echo?.socketId();
    if (socketId) {
        headers['X-Socket-ID'] = socketId;
    }

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    if (!response.ok) {
        let message = 'Coś poszło nie tak.';
        try {
            message = (await response.json()).message || message;
        } catch {
            // Response had no JSON body.
        }
        throw new HttpError(response.status, message);
    }

    if (response.status === 204) {
        return null;
    }

    const json = await response.json();
    return json.data ?? json;
}

export const http = {
    post: (url, body) => request('POST', url, body ?? {}),
    put: (url, body) => request('PUT', url, body ?? {}),
    patch: (url, body) => request('PATCH', url, body ?? {}),
    delete: (url) => request('DELETE', url),
};

export { xsrfToken };

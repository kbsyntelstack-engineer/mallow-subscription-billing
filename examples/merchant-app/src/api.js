import { merchant } from './merchant.js';

export async function api(method, path, body) {
    const response = await fetch(`/api${path}`, {
        method,
        headers: { 'X-Merchant': merchant, ...(body && { 'Content-Type': 'application/json' }) },
        body: body && JSON.stringify(body),
    }).catch(() => {
        throw new Error('The server cannot be reached. Is it still running?');
    });

    if (response.status === 204) return null;

    const json = await response.json();
    if (!response.ok) throw Object.assign(new Error(json.message), { status: response.status });

    return json;
}

export class PosApiError extends Error {
    constructor(message: string, public status: number, public errors: Record<string, string[]> = {}) {
        super(message);
    }
}

// Laravel session authentication; never persist customer or checkout data locally.
export async function posApi<T>(url: string, body?: object, signal?: AbortSignal): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Kesya-Session-Context': document.querySelector<HTMLMetaElement>('meta[name="kesya-session-context"]')?.content ?? '' };
    if (body) {
        headers['Content-Type'] = 'application/json';
        const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
        if (cookie) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
    }
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers, signal: signal ?? AbortSignal.timeout(30000),
        body: body ? JSON.stringify(body) : undefined,
    });
    if (response.status === 401 || response.status === 419 || (response.status === 409 && response.headers.get('X-Kesya-Session-Changed') === '1')) {
        document.documentElement.style.visibility = 'hidden';
        window.location.reload();
    }
    const json = await response.json().catch(() => null);
    if (!response.ok || !json || typeof json !== 'object' || !('data' in json)) {
        const message = response.status === 401 || response.status === 419 ? 'Sesi berakhir. Masuk kembali sebelum melanjutkan.'
            : response.status === 429 ? 'Terlalu banyak permintaan. Coba lagi nanti.'
            : response.status === 403 ? 'Akses ditolak.'
            : response.status === 422 ? 'Periksa kembali data yang dimasukkan.' : 'Respons server belum dapat dipastikan.';
        throw new PosApiError(message, response.status, json?.errors ?? {});
    }
    return json.data as T;
}

export function errorText(error: unknown): string {
    return error instanceof PosApiError ? error.message : 'Koneksi bermasalah. Periksa jaringan.';
}

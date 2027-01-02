/**
 * Shared DRY AJAX Lifecycle Manager (FIX-042)
 * Guarantees: Idle -> Loading -> Success/Error -> Idle via try/catch/finally,
 * timeout protection, AbortController support, duplicate-request prevention,
 * and safe JSON/HTML parsing without silent exceptions.
 */
const activeLocks = new WeakSet();

export function setButtonLoading(button, loading) {
    if (!button) return;
    if (loading) {
        button.disabled = true;
        button.classList.add('is-pending', 'is-loading');
        button.setAttribute('aria-busy', 'true');
    } else {
        button.disabled = false;
        button.classList.remove('is-pending', 'is-loading');
        button.removeAttribute('aria-busy');
    }
}

export function extractErrorMessage(error, fallback = 'Request failed') {
    if (!error) return fallback;
    if (error.name === 'AbortError') return '';
    if (error.isTimeout) return error.message || fallback;
    if (error.errors && typeof error.errors === 'object') {
        const flat = Object.values(error.errors).flat().filter(Boolean);
        if (flat.length) return flat.join(' / ');
    }
    if (typeof error.message === 'string' && error.message.trim() !== '') {
        return error.message;
    }
    return fallback;
}

export async function request(url, {
    method = 'GET',
    body = null,
    headers = {},
    timeoutMs = 20000,
    signal = null,
    lockTarget = null,
    loadingButton = null,
    expect = 'json',
} = {}) {
    if (lockTarget && activeLocks.has(lockTarget)) {
        return { skipped: true, ok: false, data: null };
    }
    if (lockTarget) activeLocks.add(lockTarget);
    setButtonLoading(loadingButton, true);

    const controller = new AbortController();
    let timedOut = false;
    const timer = timeoutMs > 0 ? setTimeout(() => {
        timedOut = true;
        controller.abort();
    }, timeoutMs) : null;

    const onExternalAbort = () => controller.abort();
    if (signal) {
        if (signal.aborted) {
            if (timer) clearTimeout(timer);
            if (lockTarget) activeLocks.delete(lockTarget);
            setButtonLoading(loadingButton, false);
            const abortErr = new DOMException('Aborted', 'AbortError');
            throw abortErr;
        }
        signal.addEventListener('abort', onExternalAbort, { once: true });
    }

    try {
        const mergedHeaders = {
            'X-Requested-With': 'XMLHttpRequest',
            ...(expect === 'json' ? { Accept: 'application/json' } : {}),
            ...headers,
        };
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf && method.toUpperCase() !== 'GET' && !mergedHeaders['X-CSRF-TOKEN']) {
            mergedHeaders['X-CSRF-TOKEN'] = csrf;
        }

        const response = await fetch(url, {
            method,
            body,
            headers: mergedHeaders,
            signal: controller.signal,
            credentials: 'same-origin',
        });

        let payload = null;
        if (response.status !== 204) {
            const contentType = response.headers.get('content-type') || '';
            if (expect === 'html' || contentType.includes('text/html')) {
                payload = await response.text();
            } else {
                const rawText = await response.text();
                try {
                    payload = rawText ? JSON.parse(rawText) : null;
                } catch {
                    payload = { message: rawText || response.statusText };
                }
            }
        }

        if (!response.ok) {
            const err = typeof payload === 'object' && payload !== null
                ? { ...payload, status: response.status }
                : { message: response.statusText || 'Error', status: response.status };
            throw err;
        }

        return { ok: true, status: response.status, data: payload, skipped: false };
    } catch (error) {
        if (timedOut) {
            const timeoutErr = new Error('Request timed out');
            timeoutErr.isTimeout = true;
            throw timeoutErr;
        }
        throw error;
    } finally {
        if (timer) clearTimeout(timer);
        if (signal) signal.removeEventListener('abort', onExternalAbort);
        if (lockTarget) activeLocks.delete(lockTarget);
        setButtonLoading(loadingButton, false);
    }
}

window.bwAsync = { request, setButtonLoading, extractErrorMessage };

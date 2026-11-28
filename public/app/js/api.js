import { API_BASE_URL } from './config.js';

/**
 * Custom error class representing structured API responses (422, 404, 409, 500).
 */
export class ApiError extends Error {
    /**
     * @param {string} message
     * @param {number} status
     * @param {Record<string, string[]>} [errors]
     */
    constructor(message, status, errors = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors || {};
    }
}

/**
 * Execute an HTTP request against the Laravel REST API (/api/v1).
 * Automatically sets Accept: application/json and never manually sets Content-Type for FormData.
 *
 * @param {string} endpoint Relative path under /api/v1 (e.g. '/contacts') or full relative URL ('/api/v1/contacts?page=2')
 * @param {RequestInit & { body?: any }} [options]
 * @returns {Promise<any>}
 */
export async function apiRequest(endpoint, options = {}) {
    const url = endpoint.startsWith('/api/')
        ? endpoint
        : `${API_BASE_URL}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;

    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');

    let body = options.body;
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;

    if (body !== undefined && body !== null && !isFormData && typeof body === 'object') {
        headers.set('Content-Type', 'application/json');
        body = JSON.stringify(body);
    }

    // Never manually set Content-Type for FormData so the browser sets the multipart boundary
    if (isFormData) {
        headers.delete('Content-Type');
    }

    let response;
    try {
        response = await fetch(url, {
            ...options,
            headers,
            body,
        });
    } catch {
        throw new ApiError(
            'Unable to reach the server. Please verify your local connection and try again.',
            0
        );
    }

    let payload = null;
    const contentType = response.headers.get('content-type') || '';
    if (contentType.includes('application/json')) {
        try {
            payload = await response.json();
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const message =
            (payload && typeof payload.message === 'string' && payload.message) ||
            defaultStatusMessage(response.status);
        const fieldErrors =
            payload && typeof payload.errors === 'object' && payload.errors !== null
                ? payload.errors
                : {};

        throw new ApiError(message, response.status, fieldErrors);
    }

    return payload;
}

/**
 * Fetch all invoice pages (using per_page=100) so dashboard totals accurately account
 * for every invoice in the database even when total invoices exceed 100.
 *
 * @returns {Promise<{ invoices: Array<any>, totalCount: number, totalPaidAmount: number, paidCount: number, sentCount: number, draftCount: number }>}
 */
export async function fetchAllInvoicesMetrics() {
    const firstPage = await apiRequest('/invoices?page=1&per_page=100');
    const allInvoices = Array.isArray(firstPage?.data) ? [...firstPage.data] : [];
    const lastPage = Number(firstPage?.meta?.last_page || 1);
    const totalCount = Number(firstPage?.meta?.total ?? allInvoices.length);

    if (lastPage > 1) {
        const pagePromises = [];
        for (let page = 2; page <= lastPage; page += 1) {
            pagePromises.push(apiRequest(`/invoices?page=${page}&per_page=100`));
        }
        const remainingPages = await Promise.all(pagePromises);
        for (const pagePayload of remainingPages) {
            if (Array.isArray(pagePayload?.data)) {
                allInvoices.push(...pagePayload.data);
            }
        }
    }

    let totalPaidCents = 0;
    let paidCount = 0;
    let sentCount = 0;
    let draftCount = 0;

    for (const inv of allInvoices) {
        const status = String(inv.status || '').toLowerCase();
        const amountNumber = Number.parseFloat(String(inv.amount || '0'));
        const cents = Number.isFinite(amountNumber) ? Math.round(amountNumber * 100) : 0;

        if (status === 'paid') {
            paidCount += 1;
            totalPaidCents += cents;
        } else if (status === 'sent') {
            sentCount += 1;
        } else if (status === 'draft') {
            draftCount += 1;
        }
    }

    return {
        invoices: allInvoices,
        totalCount,
        totalPaidAmount: totalPaidCents / 100,
        paidCount,
        sentCount,
        draftCount,
    };
}

/**
 * Fetch all contacts across pages (using per_page=100) for dropdown selectors.
 *
 * @returns {Promise<Array<any>>}
 */
export async function fetchAllContactsForDropdown() {
    const firstPage = await apiRequest('/contacts?page=1&per_page=100');
    const contacts = Array.isArray(firstPage?.data) ? [...firstPage.data] : [];
    const lastPage = Number(firstPage?.meta?.last_page || 1);

    if (lastPage > 1) {
        const pagePromises = [];
        for (let page = 2; page <= lastPage; page += 1) {
            pagePromises.push(apiRequest(`/contacts?page=${page}&per_page=100`));
        }
        const remainingPages = await Promise.all(pagePromises);
        for (const pagePayload of remainingPages) {
            if (Array.isArray(pagePayload?.data)) {
                contacts.push(...pagePayload.data);
            }
        }
    }

    return contacts;
}

/**
 * @param {number} status
 * @returns {string}
 */
function defaultStatusMessage(status) {
    switch (status) {
        case 404:
            return 'The requested record could not be found.';
        case 409:
            return 'This action conflicts with linked records.';
        case 422:
            return 'Please correct the highlighted validation errors.';
        default:
            return 'An unexpected server error occurred. Please try again.';
    }
}

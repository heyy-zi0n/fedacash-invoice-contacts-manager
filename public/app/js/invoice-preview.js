import { ApiError, apiRequest } from './api.js';
import {
    createElement,
    createStatusBadge,
    formatCurrency,
    formatDate,
    formatInvoiceDisplayId,
    initMobileNav,
    sanitizeStorageUrl,
} from './ui.js';

// DOM References
const actionBar = document.getElementById('preview-action-bar');
const pageHeading = document.getElementById('preview-page-heading');
const printBtn = document.getElementById('print-invoice-btn');

const loadingState = document.getElementById('preview-loading-state');
const errorState = document.getElementById('preview-error-state');
const errorHeading = document.getElementById('preview-error-heading');
const errorMessage = document.getElementById('preview-error-message');
const invoiceDocument = document.getElementById('invoice-document');

const logoContainer = document.getElementById('invoice-logo-container');
const statusContainer = document.getElementById('invoice-status-container');
const displayIdEl = document.getElementById('invoice-display-id');
const issueDateEl = document.getElementById('invoice-issue-date');
const dueDateEl = document.getElementById('invoice-due-date');

const contactNameEl = document.getElementById('invoice-contact-name');
const contactCompanyEl = document.getElementById('invoice-contact-company');
const contactEmailEl = document.getElementById('invoice-contact-email');
const contactPhoneEl = document.getElementById('invoice-contact-phone');
const bannerAmountEl = document.getElementById('invoice-banner-amount');

const descriptionCell = document.getElementById('invoice-description-cell');
const lineAmountCell = document.getElementById('invoice-line-amount-cell');
const totalAmountCell = document.getElementById('invoice-total-amount-cell');
const footerRefEl = document.getElementById('invoice-footer-ref');

/**
 * Initialize Invoice Preview screen.
 */
function init() {
    initMobileNav();

    printBtn?.addEventListener('click', () => {
        window.print();
    });

    const params = new URLSearchParams(window.location.search);
    const rawId = (params.get('id') || '').trim();

    if (!rawId || !/^\d+$/.test(rawId)) {
        showError(
            'Missing or Invalid Invoice ID',
            'Please select an invoice from the Invoices list to open its printable preview.'
        );
        return;
    }

    loadInvoicePreview(Number.parseInt(rawId, 10));
}

/**
 * Fetch invoice details and company logo setting concurrently.
 *
 * @param {number} invoiceId
 */
async function loadInvoicePreview(invoiceId) {
    setViewState('loading');

    try {
        const [invoicePayload, companyPayload] = await Promise.all([
            apiRequest(`/invoices/${invoiceId}`),
            apiRequest('/settings/company').catch(() => ({ data: { company_logo_url: null } })),
        ]);

        const invoice = invoicePayload?.data;
        if (!invoice) {
            showError('Invoice Not Found', 'The requested invoice could not be found.');
            return;
        }

        const companyLogoUrl = companyPayload?.data?.company_logo_url || null;
        renderInvoiceDocument(invoice, companyLogoUrl);
        setViewState('document');
    } catch (error) {
        if (error instanceof ApiError && error.status === 404) {
            showError(
                'Invoice Not Found',
                `Invoice #${invoiceId} does not exist or may have been deleted.`
            );
        } else {
            showError(
                'Unable to Load Invoice',
                error instanceof ApiError
                    ? error.message
                    : 'An unexpected error occurred while loading the invoice preview.'
            );
        }
    }
}

/**
 * Populate the printable invoice document safely using textContent and validated image URLs.
 *
 * @param {any} invoice
 * @param {string|null} companyLogoUrl
 */
function renderInvoiceDocument(invoice, companyLogoUrl) {
    const displayId = formatInvoiceDisplayId(invoice.id);
    const formattedAmount = formatCurrency(invoice.amount);

    document.title = `${displayId} — Invoice Preview — FedaCash`;
    if (pageHeading) {
        pageHeading.textContent = `Invoice ${displayId}`;
    }

    // 1. Company logo or clean fallback mark
    if (logoContainer) {
        logoContainer.replaceChildren();
        const safeLogoUrl = sanitizeStorageUrl(companyLogoUrl);

        if (safeLogoUrl) {
            const img = createElement('img', {
                className: 'max-h-16 max-w-56 object-contain',
                attrs: {
                    src: safeLogoUrl,
                    alt: 'Company logo',
                },
            });
            logoContainer.appendChild(img);
        } else {
            const fallbackMark = createElement('div', {
                className: 'inline-flex items-center gap-2',
            });
            const badge = createElement('span', {
                className: 'w-8 h-8 rounded-lg bg-[#3157D5] text-white flex items-center justify-center font-bold text-sm',
                text: 'FC',
            });
            const brandName = createElement('span', {
                className: 'font-bold text-lg text-[#17202A]',
                text: 'FedaCash',
            });
            fallbackMark.append(badge, brandName);
            logoContainer.appendChild(fallbackMark);
        }
    }

    // 2. Status badge & metadata
    if (statusContainer) {
        statusContainer.replaceChildren(createStatusBadge(invoice.status));
    }
    if (displayIdEl) {
        displayIdEl.textContent = displayId;
    }
    if (issueDateEl) {
        issueDateEl.textContent = formatDate(invoice.created_at);
    }
    if (dueDateEl) {
        dueDateEl.textContent = formatDate(invoice.due_date);
    }

    // 3. Recipient contact details
    const contact = invoice.contact || {};
    if (contactNameEl) {
        contactNameEl.textContent = contact.name || 'Unknown Contact';
    }
    if (contactCompanyEl) {
        contactCompanyEl.textContent = contact.company || '';
    }
    if (contactEmailEl) {
        contactEmailEl.textContent = contact.email || '';
    }
    if (contactPhoneEl) {
        contactPhoneEl.textContent = contact.phone || '';
    }

    // 4. Amounts & description
    if (bannerAmountEl) {
        bannerAmountEl.textContent = formattedAmount;
    }
    if (descriptionCell) {
        descriptionCell.textContent = invoice.description || '';
    }
    if (lineAmountCell) {
        lineAmountCell.textContent = formattedAmount;
    }
    if (totalAmountCell) {
        totalAmountCell.textContent = formattedAmount;
    }
    if (footerRefEl) {
        footerRefEl.textContent = `Reference: ${displayId} (ID: ${invoice.id}) · Status: ${String(invoice.status || '').toUpperCase()}`;
    }
}

/**
 * Show the error state card with a custom heading and message.
 *
 * @param {string} heading
 * @param {string} message
 */
function showError(heading, message) {
    if (errorHeading) {
        errorHeading.textContent = heading;
    }
    if (errorMessage) {
        errorMessage.textContent = message;
    }
    setViewState('error');
}

/**
 * @param {'loading'|'error'|'document'} mode
 */
function setViewState(mode) {
    loadingState?.classList.toggle('hidden', mode !== 'loading');
    errorState?.classList.toggle('hidden', mode !== 'error');
    invoiceDocument?.classList.toggle('hidden', mode !== 'document');
    if (actionBar) {
        actionBar.classList.toggle('hidden', mode !== 'document');
        actionBar.classList.toggle('flex', mode === 'document');
    }
}

init();

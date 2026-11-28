import { ApiError, apiRequest, fetchAllInvoicesMetrics } from './api.js';
import {
    clearFormErrors,
    confirmAction,
    createElement,
    createStatusBadge,
    formatCurrency,
    formatDate,
    formatInvoiceDisplayId,
    initMobileNav,
    sanitizeStorageUrl,
    showFormErrors,
    showToast,
    validateImageFileClient,
} from './ui.js';

const state = {
    companyLogoUrl: null,
    isUploadingLogo: false,
};

// DOM References
const refreshBtn = document.getElementById('refresh-dashboard-btn');
const errorBanner = document.getElementById('dashboard-error-banner');
const errorText = document.getElementById('dashboard-error-text');
const retryBtn = document.getElementById('dashboard-retry-btn');

const statTotalContacts = document.getElementById('stat-total-contacts');
const statTotalInvoices = document.getElementById('stat-total-invoices');
const statInvoiceBreakdown = document.getElementById('stat-invoice-breakdown');
const statTotalPaid = document.getElementById('stat-total-paid');
const statPaidCount = document.getElementById('stat-paid-count');

const recentLoading = document.getElementById('recent-invoices-loading');
const recentEmpty = document.getElementById('recent-invoices-empty');
const recentTableWrapper = document.getElementById('recent-invoices-table-wrapper');
const recentTbody = document.getElementById('recent-invoices-tbody');

const logoPreviewContainer = document.getElementById('company-logo-preview-container');
const logoForm = document.getElementById('company-logo-form');
const logoInput = document.getElementById('company-logo-input');
const uploadLogoBtn = document.getElementById('upload-logo-btn');
const removeLogoBtn = document.getElementById('remove-logo-btn');

const copyCacheCmdBtn = document.getElementById('copy-cache-cmd-btn');
const artisanCacheCmd = document.getElementById('artisan-cache-command');

/**
 * Initialize Dashboard & Company Settings page.
 */
function init() {
    initMobileNav();
    bindEvents();
    loadDashboardData();
}

function bindEvents() {
    refreshBtn?.addEventListener('click', () => loadDashboardData(true));
    retryBtn?.addEventListener('click', () => loadDashboardData(false));
    logoForm?.addEventListener('submit', handleLogoUpload);
    removeLogoBtn?.addEventListener('click', handleLogoRemove);

    copyCacheCmdBtn?.addEventListener('click', async () => {
        const cmdText = artisanCacheCmd?.textContent?.trim() || 'php artisan app:cache-clear';
        try {
            await navigator.clipboard.writeText(cmdText);
            showToast('Copied "php artisan app:cache-clear" to clipboard.', 'info');
        } catch {
            showToast(`Command: ${cmdText}`, 'info');
        }
    });
}

/**
 * Load contacts total, full multi-page invoice metrics, and company logo settings in parallel.
 *
 * @param {boolean} [isManualRefresh]
 */
async function loadDashboardData(isManualRefresh = false) {
    errorBanner?.classList.add('hidden');
    errorBanner?.classList.remove('flex');

    if (!isManualRefresh) {
        recentLoading?.classList.remove('hidden');
        recentEmpty?.classList.add('hidden');
        recentTableWrapper?.classList.add('hidden');
    }

    try {
        const [contactsPayload, invoiceMetrics, companyPayload] = await Promise.all([
            apiRequest('/contacts?page=1&per_page=1'),
            fetchAllInvoicesMetrics(),
            apiRequest('/settings/company'),
        ]);

        // 1. Update Total Contacts
        const totalContacts = Number(
            contactsPayload?.meta?.total ?? (contactsPayload?.data?.length || 0)
        );
        if (statTotalContacts) {
            statTotalContacts.textContent = String(totalContacts);
        }

        // 2. Update Total Invoices & Status Breakdown across ALL invoice pages
        if (statTotalInvoices) {
            statTotalInvoices.textContent = String(invoiceMetrics.totalCount);
        }
        if (statInvoiceBreakdown) {
            statInvoiceBreakdown.textContent = `Draft: ${invoiceMetrics.draftCount} · Sent: ${invoiceMetrics.sentCount} · Paid: ${invoiceMetrics.paidCount}`;
        }

        // 3. Update Total Paid Amount across ALL invoice pages
        if (statTotalPaid) {
            statTotalPaid.textContent = formatCurrency(invoiceMetrics.totalPaidAmount);
        }
        if (statPaidCount) {
            const count = invoiceMetrics.paidCount;
            statPaidCount.textContent = `Across ${count} paid ${count === 1 ? 'invoice' : 'invoices'}`;
        }

        // 4. Render 5 most recent invoices
        renderRecentInvoices(invoiceMetrics.invoices.slice(0, 5));

        // 5. Render Company Logo setting
        state.companyLogoUrl = companyPayload?.data?.company_logo_url || null;
        renderCompanyLogoPreview(state.companyLogoUrl);

        if (isManualRefresh) {
            showToast('Dashboard overview refreshed.', 'info');
        }
    } catch (error) {
        if (errorText) {
            errorText.textContent =
                error instanceof ApiError
                    ? error.message
                    : 'Failed to load dashboard overview data.';
        }
        errorBanner?.classList.remove('hidden');
        errorBanner?.classList.add('flex');
        recentLoading?.classList.add('hidden');
    }
}

/**
 * Render the 5 most recent invoices safely using textContent.
 *
 * @param {Array<any>} recentInvoices
 */
function renderRecentInvoices(recentInvoices) {
    recentLoading?.classList.add('hidden');

    if (!recentInvoices || recentInvoices.length === 0) {
        recentEmpty?.classList.remove('hidden');
        recentTableWrapper?.classList.add('hidden');
        return;
    }

    recentEmpty?.classList.add('hidden');
    recentTableWrapper?.classList.remove('hidden');

    if (!recentTbody) {
        return;
    }
    recentTbody.replaceChildren();

    for (const invoice of recentInvoices) {
        const tr = createElement('tr', {
            className: 'hover:bg-slate-50/80 transition-colors',
        });

        const idTd = createElement('td', {
            className: 'px-4 py-3 whitespace-nowrap font-mono text-xs font-semibold',
        });
        const idLink = createElement('a', {
            className: 'text-accent hover:underline',
            text: formatInvoiceDisplayId(invoice.id),
            attrs: {
                href: `/app/invoice-preview.html?id=${encodeURIComponent(invoice.id)}`,
            },
        });
        idTd.appendChild(idLink);

        const contactTd = createElement('td', { className: 'px-4 py-3 whitespace-nowrap' });
        const contactName = createElement('div', {
            className: 'font-medium text-text-primary',
            text: invoice.contact?.name || 'Unknown',
        });
        const contactCompany = createElement('div', {
            className: 'text-xs text-text-secondary',
            text: invoice.contact?.company || '',
        });
        contactTd.append(contactName, contactCompany);

        const amountTd = createElement('td', {
            className: 'px-4 py-3 whitespace-nowrap font-semibold text-text-primary',
            text: formatCurrency(invoice.amount),
        });

        const dueTd = createElement('td', {
            className: 'px-4 py-3 whitespace-nowrap text-xs text-text-secondary',
            text: formatDate(invoice.due_date),
        });

        const statusTd = createElement('td', { className: 'px-4 py-3 whitespace-nowrap' });
        statusTd.appendChild(createStatusBadge(invoice.status));

        const actionTd = createElement('td', {
            className: 'px-4 py-3 whitespace-nowrap text-right',
        });
        const previewBtn = createElement('a', {
            className: 'inline-flex items-center px-2.5 py-1 rounded-lg border border-border-subtle bg-surface text-xs font-medium text-accent hover:bg-slate-50',
            text: 'Preview',
            attrs: {
                href: `/app/invoice-preview.html?id=${encodeURIComponent(invoice.id)}`,
            },
        });
        actionTd.appendChild(previewBtn);

        tr.append(idTd, contactTd, amountTd, dueTd, statusTd, actionTd);
        recentTbody.appendChild(tr);
    }
}

/**
 * Render the current company logo preview or empty placeholder state.
 *
 * @param {string|null} logoUrl
 */
function renderCompanyLogoPreview(logoUrl) {
    if (!logoPreviewContainer) {
        return;
    }
    logoPreviewContainer.replaceChildren();

    const safeUrl = sanitizeStorageUrl(logoUrl);

    if (safeUrl) {
        const img = createElement('img', {
            className: 'max-h-20 max-w-full object-contain rounded',
            attrs: {
                src: safeUrl,
                alt: 'Uploaded company logo',
            },
        });
        const caption = createElement('p', {
            className: 'mt-2 text-xs font-medium text-success',
            text: 'Active company logo configured for invoice previews',
        });
        logoPreviewContainer.append(img, caption);
        removeLogoBtn?.classList.remove('hidden');
        if (uploadLogoBtn) {
            uploadLogoBtn.textContent = 'Replace Logo';
        }
    } else {
        const placeholder = createElement('p', {
            className: 'text-xs text-text-secondary',
            text: 'No company logo uploaded yet. Upload a JPG, PNG, or SVG file below.',
        });
        logoPreviewContainer.appendChild(placeholder);
        removeLogoBtn?.classList.add('hidden');
        if (uploadLogoBtn) {
            uploadLogoBtn.textContent = 'Upload Logo';
        }
    }
}

/**
 * Handle company logo upload/replacement via POST /api/v1/settings/company/logo.
 *
 * @param {SubmitEvent} event
 */
async function handleLogoUpload(event) {
    event.preventDefault();
    if (state.isUploadingLogo) {
        return;
    }

    clearFormErrors(logoForm);

    const file = logoInput?.files?.[0] || null;
    if (!file) {
        showFormErrors(logoForm, { logo: ['Please select a JPG, PNG, or SVG logo file to upload.'] });
        return;
    }

    const clientError = validateImageFileClient(file);
    if (clientError) {
        showFormErrors(logoForm, { logo: [clientError] });
        return;
    }

    state.isUploadingLogo = true;
    const originalText = uploadLogoBtn?.textContent || 'Upload Logo';
    if (uploadLogoBtn) {
        uploadLogoBtn.setAttribute('disabled', 'disabled');
        uploadLogoBtn.textContent = 'Uploading...';
    }

    try {
        const formData = new FormData();
        formData.append('logo', file);

        const response = await apiRequest('/settings/company/logo', {
            method: 'POST',
            body: formData,
        });

        state.companyLogoUrl = response?.data?.company_logo_url || null;
        renderCompanyLogoPreview(state.companyLogoUrl);
        logoForm?.reset();
        showToast(response?.message || 'Company logo uploaded successfully.', 'success');
    } catch (error) {
        if (error instanceof ApiError) {
            if (error.status === 422) {
                showFormErrors(logoForm, error.errors, error.message);
            } else {
                showFormErrors(logoForm, {}, error.message);
                showToast(error.message, 'error');
            }
        } else {
            showFormErrors(logoForm, {}, 'Failed to upload company logo.');
        }
    } finally {
        state.isUploadingLogo = false;
        if (uploadLogoBtn) {
            uploadLogoBtn.removeAttribute('disabled');
            uploadLogoBtn.textContent = state.companyLogoUrl ? 'Replace Logo' : originalText;
        }
    }
}

/**
 * Remove the company logo via DELETE /api/v1/settings/company/logo after confirmation.
 */
async function handleLogoRemove() {
    if (!state.companyLogoUrl) {
        return;
    }

    const confirmed = await confirmAction({
        title: 'Remove Company Logo',
        message: 'Are you sure you want to remove the current company logo? Invoice previews will display the default company header until a new logo is uploaded.',
        confirmText: 'Remove Logo',
        cancelText: 'Cancel',
        variant: 'danger',
    });

    if (!confirmed) {
        return;
    }

    removeLogoBtn?.setAttribute('disabled', 'disabled');

    try {
        const response = await apiRequest('/settings/company/logo', {
            method: 'DELETE',
        });

        state.companyLogoUrl = null;
        renderCompanyLogoPreview(null);
        clearFormErrors(logoForm);
        showToast(response?.message || 'Company logo removed.', 'success');
    } catch (error) {
        showToast(
            error instanceof ApiError ? error.message : 'Failed to remove company logo.',
            'error'
        );
    } finally {
        removeLogoBtn?.removeAttribute('disabled');
    }
}

init();

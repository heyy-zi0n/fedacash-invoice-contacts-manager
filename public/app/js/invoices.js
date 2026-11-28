import { ApiError, apiRequest, fetchAllContactsForDropdown } from './api.js';
import { DEFAULT_PER_PAGE, INVOICE_STATUSES } from './config.js';
import {
    clearFormErrors,
    confirmAction,
    createAvatarNode,
    createElement,
    createStatusBadge,
    formatCurrency,
    formatDate,
    formatInvoiceDisplayId,
    initMobileNav,
    renderPagination,
    showFormErrors,
    showToast,
} from './ui.js';

const state = {
    invoices: [],
    contacts: [],
    meta: null,
    currentPage: 1,
    searchQuery: '',
    statusFilter: '',
    contactIdFilter: '',
    editingInvoice: null,
    isSubmitting: false,
};

// DOM References
const totalBadge = document.getElementById('invoices-total-badge');
const noContactsWarning = document.getElementById('no-contacts-warning');
const openCreateBtn = document.getElementById('open-create-invoice-btn');
const emptyCreateBtn = document.getElementById('empty-create-invoice-btn');

const filterForm = document.getElementById('invoices-filter-form');
const searchInput = document.getElementById('invoices-search-input');
const statusFilterSelect = document.getElementById('invoices-status-filter');
const contactFilterSelect = document.getElementById('invoices-contact-filter');
const resetFilterBtn = document.getElementById('invoices-reset-filter-btn');

const loadingState = document.getElementById('invoices-loading-state');
const errorState = document.getElementById('invoices-error-state');
const errorMessage = document.getElementById('invoices-error-message');
const retryBtn = document.getElementById('invoices-retry-btn');
const emptyState = document.getElementById('invoices-empty-state');
const emptySubtitle = document.getElementById('invoices-empty-subtitle');
const tableWrapper = document.getElementById('invoices-table-wrapper');
const tableBody = document.getElementById('invoices-table-body');
const paginationContainer = document.getElementById('invoices-pagination');

const invoiceModal = document.getElementById('invoice-modal');
const modalTitle = document.getElementById('invoice-modal-title');
const closeModalBtn = document.getElementById('close-invoice-modal-btn');
const cancelModalBtn = document.getElementById('cancel-invoice-modal-btn');
const invoiceForm = document.getElementById('invoice-form');
const submitInvoiceBtn = document.getElementById('submit-invoice-btn');

const invoiceIdInput = document.getElementById('invoice-id-input');
const contactSelect = document.getElementById('invoice-contact-select');
const amountInput = document.getElementById('invoice-amount-input');
const dueDateInput = document.getElementById('invoice-due-date-input');
const statusSelect = document.getElementById('invoice-status-select');
const descriptionInput = document.getElementById('invoice-description-input');

/**
 * Initialize Invoices page.
 */
async function init() {
    initMobileNav();
    bindEvents();

    await loadContactsListForDropdowns();
    await loadInvoices(1);

    const params = new URLSearchParams(window.location.search);
    if (params.get('action') === 'create' && state.contacts.length > 0) {
        openCreateModal();
    }
}

function bindEvents() {
    openCreateBtn?.addEventListener('click', openCreateModal);
    emptyCreateBtn?.addEventListener('click', openCreateModal);
    closeModalBtn?.addEventListener('click', closeModal);
    cancelModalBtn?.addEventListener('click', closeModal);
    retryBtn?.addEventListener('click', () => loadInvoices(state.currentPage));

    filterForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        state.searchQuery = (searchInput?.value || '').trim();
        state.statusFilter = statusFilterSelect?.value || '';
        state.contactIdFilter = contactFilterSelect?.value || '';
        loadInvoices(1);
    });

    statusFilterSelect?.addEventListener('change', () => {
        state.statusFilter = statusFilterSelect.value || '';
        loadInvoices(1);
    });

    contactFilterSelect?.addEventListener('change', () => {
        state.contactIdFilter = contactFilterSelect.value || '';
        loadInvoices(1);
    });

    resetFilterBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (statusFilterSelect) statusFilterSelect.value = '';
        if (contactFilterSelect) contactFilterSelect.value = '';

        const hadFilters =
            state.searchQuery !== '' ||
            state.statusFilter !== '' ||
            state.contactIdFilter !== '';

        state.searchQuery = '';
        state.statusFilter = '';
        state.contactIdFilter = '';

        if (hadFilters) {
            loadInvoices(1);
        }
    });

    let debounceTimer = null;
    searchInput?.addEventListener('input', () => {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => {
            const nextQuery = (searchInput.value || '').trim();
            if (nextQuery !== state.searchQuery) {
                state.searchQuery = nextQuery;
                loadInvoices(1);
            }
        }, 350);
    });

    invoiceForm?.addEventListener('submit', handleFormSubmit);
}

/**
 * Load all saved contacts to populate the invoice form dropdown and filter dropdown.
 */
async function loadContactsListForDropdowns() {
    try {
        state.contacts = await fetchAllContactsForDropdown();
        populateContactSelectors(state.contacts);

        const hasContacts = state.contacts.length > 0;
        noContactsWarning?.classList.toggle('hidden', hasContacts);
        noContactsWarning?.classList.toggle('flex', !hasContacts);

        if (!hasContacts) {
            openCreateBtn?.setAttribute('disabled', 'disabled');
            openCreateBtn?.classList.add('opacity-60', 'cursor-not-allowed');
            emptyCreateBtn?.setAttribute('disabled', 'disabled');
            emptyCreateBtn?.classList.add('opacity-60', 'cursor-not-allowed');
        } else {
            openCreateBtn?.removeAttribute('disabled');
            openCreateBtn?.classList.remove('opacity-60', 'cursor-not-allowed');
            emptyCreateBtn?.removeAttribute('disabled');
            emptyCreateBtn?.classList.remove('opacity-60', 'cursor-not-allowed');
        }
    } catch {
        // Non-fatal: invoice table will still load
    }
}

/**
 * Populate both the filter dropdown and modal contact dropdown safely via textContent.
 *
 * @param {Array<any>} contacts
 */
function populateContactSelectors(contacts) {
    if (contactSelect) {
        const currentValue = contactSelect.value;
        contactSelect.replaceChildren(
            createElement('option', {
                text: 'Select a contact...',
                attrs: { value: '' },
            })
        );
        for (const contact of contacts) {
            contactSelect.appendChild(
                createElement('option', {
                    text: `${contact.name} — ${contact.company}`,
                    attrs: { value: String(contact.id) },
                })
            );
        }
        if (currentValue) {
            contactSelect.value = currentValue;
        }
    }

    if (contactFilterSelect) {
        const currentFilter = contactFilterSelect.value;
        contactFilterSelect.replaceChildren(
            createElement('option', {
                text: 'All Contacts',
                attrs: { value: '' },
            })
        );
        for (const contact of contacts) {
            contactFilterSelect.appendChild(
                createElement('option', {
                    text: `${contact.name} (${contact.company})`,
                    attrs: { value: String(contact.id) },
                })
            );
        }
        if (currentFilter) {
            contactFilterSelect.value = currentFilter;
        }
    }
}

/**
 * Fetch paginated invoices from GET /api/v1/invoices.
 *
 * @param {number} page
 */
async function loadInvoices(page = 1) {
    state.currentPage = page;
    setViewState('loading');

    const query = new URLSearchParams({
        page: String(page),
        per_page: String(DEFAULT_PER_PAGE),
    });

    if (state.statusFilter !== '') {
        query.set('status', state.statusFilter);
    }
    if (state.contactIdFilter !== '') {
        query.set('contact_id', state.contactIdFilter);
    }
    if (state.searchQuery !== '') {
        query.set('search', state.searchQuery);
    }

    try {
        const payload = await apiRequest(`/invoices?${query.toString()}`);
        state.invoices = Array.isArray(payload?.data) ? payload.data : [];
        state.meta = payload?.meta || null;

        if (totalBadge) {
            totalBadge.textContent = String(state.meta?.total ?? state.invoices.length);
        }

        if (state.invoices.length === 0) {
            const hasActiveFilters =
                state.searchQuery !== '' ||
                state.statusFilter !== '' ||
                state.contactIdFilter !== '';

            if (emptySubtitle) {
                emptySubtitle.textContent = hasActiveFilters
                    ? 'No invoices matched your active filters. Try resetting the search or status filter.'
                    : 'Create an invoice linked to one of your business contacts to start tracking billing and payments.';
            }
            setViewState('empty');
            renderPagination(paginationContainer, { total: 0 }, () => {});
            return;
        }

        renderInvoicesTable(state.invoices);
        renderPagination(paginationContainer, state.meta, (targetPage) => {
            loadInvoices(targetPage);
        });
        setViewState('table');
    } catch (error) {
        if (errorMessage) {
            errorMessage.textContent =
                error instanceof ApiError
                    ? error.message
                    : 'Failed to load invoices from the server.';
        }
        setViewState('error');
    }
}

/**
 * Render invoice rows safely using textContent and DOM creation helpers.
 *
 * @param {Array<any>} invoices
 */
function renderInvoicesTable(invoices) {
    if (!tableBody) {
        return;
    }
    tableBody.replaceChildren();

    for (const invoice of invoices) {
        const tr = createElement('tr', {
            className: 'hover:bg-slate-50/80 transition-colors',
        });

        // 1. Invoice display identifier (e.g. INV-0001; numeric ID used in links/API)
        const idTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap font-mono text-xs font-semibold text-text-primary',
        });
        const previewIdLink = createElement('a', {
            className: 'text-accent hover:underline focus:outline-none focus:ring-2 focus:ring-accent rounded',
            text: formatInvoiceDisplayId(invoice.id),
            attrs: {
                href: `/app/invoice-preview.html?id=${encodeURIComponent(invoice.id)}`,
                title: `Preview invoice ${formatInvoiceDisplayId(invoice.id)}`,
            },
        });
        idTd.appendChild(previewIdLink);

        // 2. Contact cell
        const contactTd = createElement('td', { className: 'px-5 py-3.5 whitespace-nowrap' });
        const contactFlex = createElement('div', { className: 'flex items-center gap-2.5' });
        const avatar = createAvatarNode(invoice.contact || { name: '?' }, 'sm');
        const contactTextWrap = createElement('div');
        const contactName = createElement('div', {
            className: 'font-semibold text-text-primary',
            text: invoice.contact?.name || 'Unknown Contact',
        });
        const contactCompany = createElement('div', {
            className: 'text-xs text-text-secondary',
            text: invoice.contact?.company || '',
        });
        contactTextWrap.append(contactName, contactCompany);
        contactFlex.append(avatar, contactTextWrap);
        contactTd.appendChild(contactFlex);

        // 3. Description cell
        const descTd = createElement('td', {
            className: 'px-5 py-3.5 max-w-xs truncate text-text-secondary',
            text: invoice.description,
            attrs: { title: invoice.description || '' },
        });

        // 4. Amount cell
        const amountTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap font-semibold text-text-primary',
            text: formatCurrency(invoice.amount),
        });

        // 5. Due date cell
        const dueDateTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap text-text-secondary',
            text: formatDate(invoice.due_date),
        });

        // 6. Status badge cell
        const statusTd = createElement('td', { className: 'px-5 py-3.5 whitespace-nowrap' });
        statusTd.appendChild(createStatusBadge(invoice.status));

        // 7. Actions cell: Preview, Edit, Delete
        const actionsTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap text-right',
        });
        const actionsGroup = createElement('div', {
            className: 'inline-flex items-center justify-end gap-2',
        });

        const previewLink = createElement('a', {
            className: 'px-2.5 py-1.5 rounded-lg border border-border-subtle bg-accent-soft text-xs font-medium text-accent hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-accent',
            text: 'Preview',
            attrs: {
                href: `/app/invoice-preview.html?id=${encodeURIComponent(invoice.id)}`,
                'aria-label': `Preview invoice ${formatInvoiceDisplayId(invoice.id)}`,
            },
        });

        const editBtn = createElement('button', {
            className: 'px-2.5 py-1.5 rounded-lg border border-border-subtle bg-surface text-xs font-medium text-text-primary hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent',
            text: 'Edit',
            attrs: {
                type: 'button',
                'aria-label': `Edit invoice ${formatInvoiceDisplayId(invoice.id)}`,
            },
        });
        editBtn.addEventListener('click', () => openEditModal(invoice));

        const deleteBtn = createElement('button', {
            className: 'px-2.5 py-1.5 rounded-lg border border-red-200 bg-red-50 text-xs font-medium text-danger hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-danger',
            text: 'Delete',
            attrs: {
                type: 'button',
                'aria-label': `Delete invoice ${formatInvoiceDisplayId(invoice.id)}`,
            },
        });
        deleteBtn.addEventListener('click', () => handleDeleteInvoice(invoice));

        actionsGroup.append(previewLink, editBtn, deleteBtn);
        actionsTd.appendChild(actionsGroup);

        tr.append(idTd, contactTd, descTd, amountTd, dueDateTd, statusTd, actionsTd);
        tableBody.appendChild(tr);
    }
}

/**
 * Open modal for creating a new invoice.
 */
function openCreateModal() {
    if (state.contacts.length === 0) {
        showToast('Please create a contact first before issuing an invoice.', 'warning');
        return;
    }

    state.editingInvoice = null;
    clearFormErrors(invoiceForm);
    invoiceForm?.reset();

    if (invoiceIdInput) {
        invoiceIdInput.value = '';
    }
    if (statusSelect) {
        statusSelect.value = 'draft';
    }
    if (dueDateInput && !dueDateInput.value) {
        const defaultDue = new Date();
        defaultDue.setDate(defaultDue.getDate() + 14);
        dueDateInput.value = defaultDue.toISOString().slice(0, 10);
    }
    if (modalTitle) {
        modalTitle.textContent = 'Create Invoice';
    }
    if (submitInvoiceBtn) {
        submitInvoiceBtn.textContent = 'Create Invoice';
    }

    invoiceModal?.showModal();
    contactSelect?.focus();
}

/**
 * Open modal pre-populated with an existing invoice's details.
 *
 * @param {any} invoice
 */
function openEditModal(invoice) {
    state.editingInvoice = invoice;
    clearFormErrors(invoiceForm);
    invoiceForm?.reset();

    if (invoiceIdInput) {
        invoiceIdInput.value = String(invoice.id);
    }
    if (contactSelect) {
        contactSelect.value = String(invoice.contact_id || '');
    }
    if (amountInput) {
        amountInput.value = String(invoice.amount || '');
    }
    if (dueDateInput) {
        dueDateInput.value = String(invoice.due_date || '').slice(0, 10);
    }
    if (statusSelect) {
        statusSelect.value = String(invoice.status || 'draft').toLowerCase();
    }
    if (descriptionInput) {
        descriptionInput.value = invoice.description || '';
    }
    if (modalTitle) {
        modalTitle.textContent = `Edit Invoice ${formatInvoiceDisplayId(invoice.id)}`;
    }
    if (submitInvoiceBtn) {
        submitInvoiceBtn.textContent = 'Save Changes';
    }

    invoiceModal?.showModal();
    contactSelect?.focus();
}

function closeModal() {
    if (invoiceModal?.open) {
        invoiceModal.close();
    }
}

/**
 * Validate invoice form fields on the client before submitting.
 *
 * @returns {Record<string, string[]>}
 */
function validateInvoiceFormClient() {
    const errors = {};
    const contactId = (contactSelect?.value || '').trim();
    const amountRaw = (amountInput?.value || '').trim();
    const dueDate = (dueDateInput?.value || '').trim();
    const status = (statusSelect?.value || '').trim().toLowerCase();
    const description = (descriptionInput?.value || '').trim();

    if (!contactId || !/^\d+$/.test(contactId)) {
        errors.contact_id = ['Please select a valid contact.'];
    }

    const amountNum = Number.parseFloat(amountRaw);
    if (!amountRaw || !Number.isFinite(amountNum) || amountNum <= 0) {
        errors.amount = ['The amount must be a positive number greater than 0.'];
    } else if (!/^\d+(\.\d{1,2})?$/.test(amountRaw)) {
        errors.amount = ['The amount may have at most 2 decimal places.'];
    } else if (amountNum > 9999999999.99) {
        errors.amount = ['The amount exceeds the maximum allowed limit.'];
    }

    if (!dueDate || !/^\d{4}-\d{2}-\d{2}$/.test(dueDate)) {
        errors.due_date = ['Please enter a valid due date (YYYY-MM-DD).'];
    }

    if (!INVOICE_STATUSES.includes(status)) {
        errors.status = ['The status must be draft, sent, or paid.'];
    }

    if (!description) {
        errors.description = ['The description field is required.'];
    } else if (description.length > 5000) {
        errors.description = ['The description may not exceed 5000 characters.'];
    }

    return errors;
}

/**
 * Handle create or update invoice form submission.
 * Preserves form values on validation errors.
 *
 * @param {SubmitEvent} event
 */
async function handleFormSubmit(event) {
    event.preventDefault();
    if (state.isSubmitting) {
        return;
    }

    clearFormErrors(invoiceForm);

    const clientErrors = validateInvoiceFormClient();
    if (Object.keys(clientErrors).length > 0) {
        showFormErrors(invoiceForm, clientErrors);
        return;
    }

    const payload = {
        contact_id: Number.parseInt(contactSelect.value, 10),
        amount: amountInput.value.trim(),
        due_date: dueDateInput.value.trim(),
        status: statusSelect.value.trim().toLowerCase(),
        description: descriptionInput.value.trim(),
    };

    state.isSubmitting = true;
    const originalBtnText = submitInvoiceBtn?.textContent || 'Save Invoice';
    if (submitInvoiceBtn) {
        submitInvoiceBtn.setAttribute('disabled', 'disabled');
        submitInvoiceBtn.textContent = 'Saving...';
    }

    try {
        if (!state.editingInvoice) {
            await apiRequest('/invoices', {
                method: 'POST',
                body: payload,
            });
            closeModal();
            showToast('Invoice created successfully.', 'success');
            await loadInvoices(1);
        } else {
            const invoiceId = state.editingInvoice.id;
            await apiRequest(`/invoices/${invoiceId}`, {
                method: 'PUT',
                body: payload,
            });
            closeModal();
            showToast('Invoice updated successfully.', 'success');
            await loadInvoices(state.currentPage);
        }
    } catch (error) {
        if (error instanceof ApiError) {
            if (error.status === 422) {
                showFormErrors(invoiceForm, error.errors, error.message);
            } else {
                showFormErrors(invoiceForm, {}, error.message);
                showToast(error.message, 'error');
            }
        } else {
            showFormErrors(invoiceForm, {}, 'An unexpected error occurred while saving the invoice.');
        }
    } finally {
        state.isSubmitting = false;
        if (submitInvoiceBtn) {
            submitInvoiceBtn.removeAttribute('disabled');
            submitInvoiceBtn.textContent = originalBtnText;
        }
    }
}

/**
 * Prompt for confirmation and delete an invoice via DELETE /api/v1/invoices/{id}.
 *
 * @param {any} invoice
 */
async function handleDeleteInvoice(invoice) {
    const displayId = formatInvoiceDisplayId(invoice.id);
    const contactName = invoice.contact?.name || 'this contact';

    const confirmed = await confirmAction({
        title: `Delete Invoice ${displayId}`,
        message: `Are you sure you want to delete invoice ${displayId} for ${contactName} (${formatCurrency(invoice.amount)})? This action cannot be undone.`,
        confirmText: 'Delete Invoice',
        cancelText: 'Cancel',
        variant: 'danger',
    });

    if (!confirmed) {
        return;
    }

    try {
        const response = await apiRequest(`/invoices/${invoice.id}`, {
            method: 'DELETE',
        });

        showToast(response?.message || 'Invoice deleted successfully.', 'success');
        const nextPage =
            state.invoices.length === 1 && state.currentPage > 1
                ? state.currentPage - 1
                : state.currentPage;
        await loadInvoices(nextPage);
    } catch (error) {
        showToast(
            error instanceof ApiError ? error.message : 'Failed to delete invoice.',
            'error'
        );
    }
}

/**
 * Toggle visibility between loading, error, empty, and table states.
 *
 * @param {'loading'|'error'|'empty'|'table'} mode
 */
function setViewState(mode) {
    loadingState?.classList.toggle('hidden', mode !== 'loading');
    errorState?.classList.toggle('hidden', mode !== 'error');
    emptyState?.classList.toggle('hidden', mode !== 'empty');
    tableWrapper?.classList.toggle('hidden', mode !== 'table');
}

init();

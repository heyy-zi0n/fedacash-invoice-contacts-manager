import { ApiError, apiRequest } from './api.js';
import { DEFAULT_PER_PAGE } from './config.js';
import {
    clearFormErrors,
    confirmAction,
    createAvatarNode,
    createElement,
    initMobileNav,
    renderPagination,
    showFormErrors,
    showToast,
    validateImageFileClient,
} from './ui.js';

const state = {
    contacts: [],
    meta: null,
    currentPage: 1,
    searchQuery: '',
    editingContact: null,
    isSubmitting: false,
};

// DOM References
const totalBadge = document.getElementById('contacts-total-badge');
const searchForm = document.getElementById('contacts-search-form');
const searchInput = document.getElementById('contacts-search-input');
const clearSearchBtn = document.getElementById('contacts-clear-search-btn');

const loadingState = document.getElementById('contacts-loading-state');
const errorState = document.getElementById('contacts-error-state');
const errorMessage = document.getElementById('contacts-error-message');
const retryBtn = document.getElementById('contacts-retry-btn');
const emptyState = document.getElementById('contacts-empty-state');
const emptySubtitle = document.getElementById('contacts-empty-subtitle');
const tableWrapper = document.getElementById('contacts-table-wrapper');
const tableBody = document.getElementById('contacts-table-body');
const paginationContainer = document.getElementById('contacts-pagination');

const openAddBtn = document.getElementById('open-add-contact-btn');
const emptyAddBtn = document.getElementById('empty-add-contact-btn');
const contactModal = document.getElementById('contact-modal');
const modalTitle = document.getElementById('contact-modal-title');
const closeModalBtn = document.getElementById('close-contact-modal-btn');
const cancelModalBtn = document.getElementById('cancel-contact-modal-btn');
const contactForm = document.getElementById('contact-form');
const submitContactBtn = document.getElementById('submit-contact-btn');

const contactIdInput = document.getElementById('contact-id-input');
const nameInput = document.getElementById('contact-name-input');
const emailInput = document.getElementById('contact-email-input');
const phoneInput = document.getElementById('contact-phone-input');
const companyInput = document.getElementById('contact-company-input');
const imageInput = document.getElementById('contact-image-input');
const currentImageBox = document.getElementById('current-contact-image-box');
const currentImagePreview = document.getElementById('current-contact-image-preview');
const removeImageBtn = document.getElementById('remove-contact-image-btn');

/**
 * Initialize Contacts page.
 */
function init() {
    initMobileNav();

    // Check URL query parameters for ?action=create or ?search=
    const params = new URLSearchParams(window.location.search);
    if (params.get('search')) {
        state.searchQuery = params.get('search').trim();
        if (searchInput) {
            searchInput.value = state.searchQuery;
        }
    }

    bindEvents();
    loadContacts(1);

    if (params.get('action') === 'create') {
        openCreateModal();
    }
}

function bindEvents() {
    openAddBtn?.addEventListener('click', openCreateModal);
    emptyAddBtn?.addEventListener('click', openCreateModal);
    closeModalBtn?.addEventListener('click', closeModal);
    cancelModalBtn?.addEventListener('click', closeModal);
    retryBtn?.addEventListener('click', () => loadContacts(state.currentPage));

    searchForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        state.searchQuery = (searchInput?.value || '').trim();
        loadContacts(1);
    });

    clearSearchBtn?.addEventListener('click', () => {
        if (searchInput) {
            searchInput.value = '';
        }
        if (state.searchQuery !== '') {
            state.searchQuery = '';
            loadContacts(1);
        }
    });

    let debounceTimer = null;
    searchInput?.addEventListener('input', () => {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => {
            const nextQuery = (searchInput.value || '').trim();
            if (nextQuery !== state.searchQuery) {
                state.searchQuery = nextQuery;
                loadContacts(1);
            }
        }, 350);
    });

    removeImageBtn?.addEventListener('click', handleRemoveExistingImage);
    contactForm?.addEventListener('submit', handleFormSubmit);
}

/**
 * Fetch paginated contacts from GET /api/v1/contacts.
 *
 * @param {number} page
 */
async function loadContacts(page = 1) {
    state.currentPage = page;
    setViewState('loading');

    const query = new URLSearchParams({
        page: String(page),
        per_page: String(DEFAULT_PER_PAGE),
    });

    if (state.searchQuery !== '') {
        query.set('search', state.searchQuery);
    }

    try {
        const payload = await apiRequest(`/contacts?${query.toString()}`);
        state.contacts = Array.isArray(payload?.data) ? payload.data : [];
        state.meta = payload?.meta || null;

        if (totalBadge) {
            totalBadge.textContent = String(state.meta?.total ?? state.contacts.length);
        }

        if (state.contacts.length === 0) {
            if (emptySubtitle) {
                emptySubtitle.textContent = state.searchQuery
                    ? `No contacts matched "${state.searchQuery}". Try adjusting or resetting your search filter.`
                    : 'Add your first business contact so you can associate invoices with that person or company.';
            }
            setViewState('empty');
            renderPagination(paginationContainer, { total: 0 }, () => {});
            return;
        }

        renderContactsTable(state.contacts);
        renderPagination(paginationContainer, state.meta, (targetPage) => {
            loadContacts(targetPage);
        });
        setViewState('table');
    } catch (error) {
        if (errorMessage) {
            errorMessage.textContent =
                error instanceof ApiError
                    ? error.message
                    : 'Failed to load contacts from the server.';
        }
        setViewState('error');
    }
}

/**
 * Render contact rows safely using textContent and DOM creation helpers.
 *
 * @param {Array<any>} contacts
 */
function renderContactsTable(contacts) {
    if (!tableBody) {
        return;
    }
    tableBody.replaceChildren();

    for (const contact of contacts) {
        const tr = createElement('tr', {
            className: 'hover:bg-slate-50/80 transition-colors',
        });

        // 1. Avatar + Name + Company subtitle cell (matches Invoices page Contact cell)
        const nameTd = createElement('td', { className: 'px-5 py-3.5 whitespace-nowrap' });
        const nameFlex = createElement('div', { className: 'flex items-center gap-2.5' });
        const avatar = createAvatarNode(contact, 'sm');
        const nameTextWrap = createElement('div');
        const nameTitle = createElement('div', {
            className: 'font-semibold text-text-primary',
            text: contact.name,
        });
        const nameCompany = createElement('div', {
            className: 'text-xs text-text-secondary',
            text: contact.company || '',
        });
        nameTextWrap.append(nameTitle, nameCompany);
        nameFlex.append(avatar, nameTextWrap);
        nameTd.appendChild(nameFlex);

        // 2. Email cell
        const emailTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap text-text-secondary',
            text: contact.email,
        });

        // 3. Phone cell
        const phoneTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap text-text-secondary',
            text: contact.phone,
        });

        // 4. Company cell
        const companyTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap font-medium text-text-primary',
            text: contact.company,
        });

        // 5. Invoices count cell
        const invoicesCount = Number(contact.invoices_count || 0);
        const invoicesTd = createElement('td', { className: 'px-5 py-3.5 whitespace-nowrap' });
        const countBadge = createElement('span', {
            className: `inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                invoicesCount > 0
                    ? 'bg-accent-soft text-accent'
                    : 'bg-slate-100 text-text-secondary'
            }`,
            text: `${invoicesCount} ${invoicesCount === 1 ? 'invoice' : 'invoices'}`,
        });
        invoicesTd.appendChild(countBadge);

        // 6. Actions cell
        const actionsTd = createElement('td', {
            className: 'px-5 py-3.5 whitespace-nowrap text-right',
        });
        const actionsGroup = createElement('div', {
            className: 'inline-flex items-center justify-end gap-2',
        });

        const editBtn = createElement('button', {
            className: 'px-2.5 py-1.5 rounded-lg border border-border-subtle bg-surface text-xs font-medium text-text-primary hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent',
            text: 'Edit',
            attrs: {
                type: 'button',
                'aria-label': `Edit ${contact.name}`,
            },
        });
        editBtn.addEventListener('click', () => openEditModal(contact));

        const deleteBtn = createElement('button', {
            className: 'px-2.5 py-1.5 rounded-lg border border-red-200 bg-red-50 text-xs font-medium text-danger hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-danger',
            text: 'Delete',
            attrs: {
                type: 'button',
                'aria-label': `Delete ${contact.name}`,
            },
        });
        deleteBtn.addEventListener('click', () => handleDeleteContact(contact));

        actionsGroup.append(editBtn, deleteBtn);
        actionsTd.appendChild(actionsGroup);

        tr.append(nameTd, emailTd, phoneTd, companyTd, invoicesTd, actionsTd);
        tableBody.appendChild(tr);
    }
}

/**
 * Open modal for creating a new contact.
 */
function openCreateModal() {
    state.editingContact = null;
    clearFormErrors(contactForm);
    contactForm?.reset();

    if (contactIdInput) {
        contactIdInput.value = '';
    }
    if (modalTitle) {
        modalTitle.textContent = 'Add Contact';
    }
    if (submitContactBtn) {
        submitContactBtn.textContent = 'Create Contact';
    }
    currentImageBox?.classList.add('hidden');
    currentImageBox?.classList.remove('flex');

    contactModal?.showModal();
    nameInput?.focus();
}

/**
 * Open modal pre-populated with an existing contact's details.
 *
 * @param {any} contact
 */
function openEditModal(contact) {
    state.editingContact = contact;
    clearFormErrors(contactForm);
    contactForm?.reset();

    if (contactIdInput) {
        contactIdInput.value = String(contact.id);
    }
    if (nameInput) {
        nameInput.value = contact.name || '';
    }
    if (emailInput) {
        emailInput.value = contact.email || '';
    }
    if (phoneInput) {
        phoneInput.value = contact.phone || '';
    }
    if (companyInput) {
        companyInput.value = contact.company || '';
    }
    if (modalTitle) {
        modalTitle.textContent = 'Edit Contact';
    }
    if (submitContactBtn) {
        submitContactBtn.textContent = 'Save Changes';
    }

    syncCurrentImagePreview(contact);

    contactModal?.showModal();
    nameInput?.focus();
}

/**
 * Update the current profile image preview block inside the edit modal.
 *
 * @param {any} contact
 */
function syncCurrentImagePreview(contact) {
    if (!currentImageBox || !currentImagePreview) {
        return;
    }

    if (contact?.profile_image_url) {
        currentImagePreview.replaceChildren(createAvatarNode(contact, 'md'));
        currentImageBox.classList.remove('hidden');
        currentImageBox.classList.add('flex');
    } else {
        currentImagePreview.replaceChildren();
        currentImageBox.classList.add('hidden');
        currentImageBox.classList.remove('flex');
    }
}

function closeModal() {
    if (contactModal?.open) {
        contactModal.close();
    }
}

/**
 * Remove the currently saved profile image on an existing contact via DELETE /api/v1/contacts/{id}/profile-image.
 */
async function handleRemoveExistingImage() {
    const contact = state.editingContact;
    if (!contact || !contact.id) {
        return;
    }

    removeImageBtn?.setAttribute('disabled', 'disabled');

    try {
        const response = await apiRequest(`/contacts/${contact.id}/profile-image`, {
            method: 'DELETE',
        });

        state.editingContact = response?.data || {
            ...contact,
            profile_image_url: null,
        };
        syncCurrentImagePreview(state.editingContact);
        showToast('Contact profile image removed.', 'success');
        await loadContacts(state.currentPage);
    } catch (error) {
        showToast(
            error instanceof ApiError ? error.message : 'Failed to remove profile image.',
            'error'
        );
    } finally {
        removeImageBtn?.removeAttribute('disabled');
    }
}

/**
 * Validate form inputs client-side before sending to the server.
 *
 * @returns {Record<string, string[]>}
 */
function validateContactFormClient() {
    const errors = {};
    const name = (nameInput?.value || '').trim();
    const email = (emailInput?.value || '').trim();
    const phone = (phoneInput?.value || '').trim();
    const company = (companyInput?.value || '').trim();
    const file = imageInput?.files?.[0] || null;

    if (!name) {
        errors.name = ['The name field is required.'];
    } else if (name.length > 150) {
        errors.name = ['The name may not be greater than 150 characters.'];
    }

    if (!email) {
        errors.email = ['The email field is required.'];
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        errors.email = ['The email field must be a valid email address.'];
    }

    if (!phone) {
        errors.phone = ['The phone field is required.'];
    } else if (!/^[0-9+\-\s().]+$/.test(phone)) {
        errors.phone = [
            'The phone field may only contain digits, spaces, and standard telephone symbols (+, -, (, ), .).',
        ];
    }

    if (!company) {
        errors.company = ['The company field is required.'];
    } else if (company.length > 180) {
        errors.company = ['The company may not be greater than 180 characters.'];
    }

    const imageError = validateImageFileClient(file);
    if (imageError) {
        errors.profile_image = [imageError];
    }

    return errors;
}

/**
 * Handle create or update contact form submission.
 * Preserves user input when validation fails.
 *
 * @param {SubmitEvent} event
 */
async function handleFormSubmit(event) {
    event.preventDefault();
    if (state.isSubmitting) {
        return;
    }

    clearFormErrors(contactForm);

    const clientErrors = validateContactFormClient();
    if (Object.keys(clientErrors).length > 0) {
        showFormErrors(contactForm, clientErrors);
        return;
    }

    const name = (nameInput?.value || '').trim();
    const email = (emailInput?.value || '').trim();
    const phone = (phoneInput?.value || '').trim();
    const company = (companyInput?.value || '').trim();
    const imageFile = imageInput?.files?.[0] || null;

    state.isSubmitting = true;
    const originalBtnText = submitContactBtn?.textContent || 'Save Contact';
    if (submitContactBtn) {
        submitContactBtn.setAttribute('disabled', 'disabled');
        submitContactBtn.textContent = 'Saving...';
    }

    try {
        if (!state.editingContact) {
            // Create new contact (use FormData if image included, or JSON otherwise)
            if (imageFile) {
                const formData = new FormData();
                formData.append('name', name);
                formData.append('email', email);
                formData.append('phone', phone);
                formData.append('company', company);
                formData.append('profile_image', imageFile);

                await apiRequest('/contacts', {
                    method: 'POST',
                    body: formData,
                });
            } else {
                await apiRequest('/contacts', {
                    method: 'POST',
                    body: { name, email, phone, company },
                });
            }

            closeModal();
            showToast('Contact created successfully.', 'success');
            await loadContacts(1);
        } else {
            // Update existing contact via PUT /api/v1/contacts/{id}
            const contactId = state.editingContact.id;

            await apiRequest(`/contacts/${contactId}`, {
                method: 'PUT',
                body: { name, email, phone, company },
            });

            // If a replacement profile image was selected, upload via dedicated POST /api/v1/contacts/{id}/profile-image
            if (imageFile) {
                const imageFormData = new FormData();
                imageFormData.append('profile_image', imageFile);

                await apiRequest(`/contacts/${contactId}/profile-image`, {
                    method: 'POST',
                    body: imageFormData,
                });
            }

            closeModal();
            showToast('Contact updated successfully.', 'success');
            await loadContacts(state.currentPage);
        }
    } catch (error) {
        if (error instanceof ApiError) {
            if (error.status === 422) {
                showFormErrors(contactForm, error.errors, error.message);
            } else {
                showFormErrors(contactForm, {}, error.message);
                showToast(error.message, 'error');
            }
        } else {
            showFormErrors(contactForm, {}, 'An unexpected error occurred while saving the contact.');
        }
    } finally {
        state.isSubmitting = false;
        if (submitContactBtn) {
            submitContactBtn.removeAttribute('disabled');
            submitContactBtn.textContent = originalBtnText;
        }
    }
}

/**
 * Prompt for confirmation and delete a contact via DELETE /api/v1/contacts/{id}.
 * Displays a clear conflict message on HTTP 409 when linked invoices exist.
 *
 * @param {any} contact
 */
async function handleDeleteContact(contact) {
    const confirmed = await confirmAction({
        title: 'Delete Contact',
        message: `Are you sure you want to delete "${contact.name}" (${contact.company})? Contacts with linked invoices cannot be deleted.`,
        confirmText: 'Delete Contact',
        cancelText: 'Cancel',
        variant: 'danger',
    });

    if (!confirmed) {
        return;
    }

    try {
        const response = await apiRequest(`/contacts/${contact.id}`, {
            method: 'DELETE',
        });

        showToast(response?.message || 'Contact deleted successfully.', 'success');
        const nextPage =
            state.contacts.length === 1 && state.currentPage > 1
                ? state.currentPage - 1
                : state.currentPage;
        await loadContacts(nextPage);
    } catch (error) {
        if (error instanceof ApiError && error.status === 409) {
            showToast(error.message, 'warning');
        } else {
            showToast(
                error instanceof ApiError ? error.message : 'Failed to delete contact.',
                'error'
            );
        }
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

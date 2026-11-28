import {
    ALLOWED_IMAGE_EXTENSIONS,
    ALLOWED_IMAGE_MIMES,
    MAX_UPLOAD_BYTES,
} from './config.js';

/**
 * Create a DOM element with safe attributes and textContent.
 *
 * @param {string} tag
 * @param {Object} [options]
 * @param {string} [options.className]
 * @param {string} [options.text]
 * @param {Record<string, string>} [options.attrs]
 * @returns {HTMLElement}
 */
export function createElement(tag, { className = '', text = '', attrs = {} } = {}) {
    const el = document.createElement(tag);
    if (className) {
        el.className = className;
    }
    if (text !== '' && text !== undefined && text !== null) {
        el.textContent = String(text);
    }
    for (const [key, value] of Object.entries(attrs)) {
        if (value !== undefined && value !== null) {
            el.setAttribute(key, String(value));
        }
    }
    return el;
}

/**
 * Validate that a public storage image URL is safe to bind to an <img> src attribute.
 * Only permits root-relative '/storage/...' paths returned by the backend.
 *
 * @param {unknown} url
 * @returns {string|null}
 */
export function sanitizeStorageUrl(url) {
    if (typeof url !== 'string') {
        return null;
    }
    const trimmed = url.trim();
    if (!trimmed.startsWith('/storage/') || trimmed.includes('..') || trimmed.includes('\\')) {
        return null;
    }
    return trimmed;
}

/**
 * Extract 1–2 uppercase initials from a contact or company name.
 *
 * @param {string} name
 * @returns {string}
 */
export function getInitials(name) {
    const parts = String(name || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (parts.length === 0) {
        return '?';
    }
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

/**
 * Build a contact avatar element (either a validated <img> or a fallback initials badge).
 *
 * @param {{ name?: string, profile_image_url?: string|null }} contact
 * @param {'sm'|'md'|'lg'} [size]
 * @returns {HTMLElement}
 */
export function createAvatarNode(contact, size = 'md') {
    const dimensions = {
        sm: 'w-8 h-8 text-xs',
        md: 'w-10 h-10 text-sm',
        lg: 'w-14 h-14 text-base',
    }[size] || 'w-10 h-10 text-sm';

    const safeUrl = sanitizeStorageUrl(contact?.profile_image_url);
    const label = contact?.name ? `${contact.name} profile image` : 'Contact profile image';

    if (safeUrl) {
        const wrapper = createElement('div', {
            className: `${dimensions} rounded-full overflow-hidden border border-border-subtle bg-slate-100 shrink-0 flex items-center justify-center`,
        });
        const img = createElement('img', {
            className: 'w-full h-full object-cover',
            attrs: {
                src: safeUrl,
                alt: label,
                loading: 'lazy',
            },
        });
        img.addEventListener('error', () => {
            wrapper.replaceChildren(
                createElement('span', {
                    className: 'font-semibold text-accent',
                    text: getInitials(contact?.name || ''),
                })
            );
        });
        wrapper.appendChild(img);
        return wrapper;
    }

    return createElement('div', {
        className: `${dimensions} rounded-full border border-border-subtle bg-accent-soft text-accent font-semibold shrink-0 flex items-center justify-center select-none`,
        text: getInitials(contact?.name || ''),
        attrs: { 'aria-hidden': 'true' },
    });
}

/**
 * Format an invoice numeric ID for display only (e.g. 1 -> "#INV-0001").
 * Numeric IDs are always used in API calls.
 *
 * @param {number|string} id
 * @returns {string}
 */
export function formatInvoiceDisplayId(id) {
    const num = Number.parseInt(String(id), 10);
    if (!Number.isFinite(num) || num <= 0) {
        return `#${id}`;
    }
    return `INV-${String(num).padStart(4, '0')}`;
}

/**
 * Format a numeric or decimal string monetary value cleanly to 2 decimal places.
 *
 * @param {number|string} amount
 * @returns {string}
 */
export function formatCurrency(amount) {
    const num = Number.parseFloat(String(amount ?? '0'));
    if (!Number.isFinite(num)) {
        return '$0.00';
    }
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(num);
}

/**
 * Format a YYYY-MM-DD or ISO date string for readable display while preserving the raw date.
 *
 * @param {string|null|undefined} dateString
 * @returns {string}
 */
export function formatDate(dateString) {
    if (!dateString || typeof dateString !== 'string') {
        return '—';
    }
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(dateString.trim());
    if (match) {
        const year = Number(match[1]);
        const month = Number(match[2]) - 1;
        const day = Number(match[3]);
        const date = new Date(Date.UTC(year, month, day));
        return new Intl.DateTimeFormat('en-US', {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
            timeZone: 'UTC',
        }).format(date);
    }
    const parsed = new Date(dateString);
    if (Number.isNaN(parsed.getTime())) {
        return dateString;
    }
    return new Intl.DateTimeFormat('en-US', {
        year: 'numeric',
        month: 'short',
        day: '2-digit',
    }).format(parsed);
}

/**
 * Create an accessible status badge for an invoice status ('draft' | 'sent' | 'paid').
 * Never relies on color alone — includes a distinct icon indicator and explicit text label.
 *
 * @param {string} status
 * @returns {HTMLElement}
 */
export function createStatusBadge(status) {
    const normalized = String(status || 'draft').toLowerCase();

    const config = {
        paid: {
            label: 'Paid',
            classes: 'bg-emerald-50 text-success border-emerald-200',
            dotClass: 'bg-success',
        },
        sent: {
            label: 'Sent',
            classes: 'bg-amber-50 text-warning border-amber-200',
            dotClass: 'bg-warning',
        },
        draft: {
            label: 'Draft',
            classes: 'bg-slate-100 text-text-secondary border-slate-300',
            dotClass: 'bg-text-secondary',
        },
    }[normalized] || {
        label: normalized,
        classes: 'bg-slate-100 text-text-secondary border-slate-300',
        dotClass: 'bg-text-secondary',
    };

    const badge = createElement('span', {
        className: `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border ${config.classes}`,
    });

    const dot = createElement('span', {
        className: `w-1.5 h-1.5 rounded-full ${config.dotClass}`,
        attrs: { 'aria-hidden': 'true' },
    });

    const text = createElement('span', {
        text: config.label,
    });

    badge.append(dot, text);
    return badge;
}

/**
 * Validate an image File on the client before uploading (JPG, PNG, SVG, max 2 MB).
 *
 * @param {File|null|undefined} file
 * @returns {string|null} Error message string if invalid, or null if valid.
 */
export function validateImageFileClient(file) {
    if (!file) {
        return null;
    }

    if (file.size <= 0) {
        return 'The selected image file is empty.';
    }

    if (file.size > MAX_UPLOAD_BYTES) {
        return 'The image must not exceed 2 MB (2,048 KB).';
    }

    const nameParts = String(file.name || '').toLowerCase().split('.');
    const ext = nameParts.length > 1 ? nameParts.pop() : '';

    if (!ALLOWED_IMAGE_EXTENSIONS.includes(ext)) {
        return 'Only JPG, PNG, and SVG image files are allowed.';
    }

    if (file.type && !ALLOWED_IMAGE_MIMES.includes(file.type.toLowerCase()) && ext !== 'svg') {
        return 'The selected file format is not supported. Please choose a valid JPG, PNG, or SVG file.';
    }

    return null;
}

/**
 * Clear all field-level validation error messages inside a form.
 * Also binds a one-time delegated input listener so fixing an invalid field clears its error immediately.
 *
 * @param {HTMLFormElement} form
 */
export function clearFormErrors(form) {
    if (!form) {
        return;
    }

    if (!form.dataset.inputErrorClearBound) {
        form.dataset.inputErrorClearBound = 'true';
        form.addEventListener('input', (event) => {
            const target = event.target;
            if (!target || !target.name) {
                return;
            }
            if (target.getAttribute('aria-invalid') === 'true') {
                target.removeAttribute('aria-invalid');
                target.classList.remove('border-danger', 'focus:ring-danger');
                const errNode = form.querySelector(`[data-error-for="${CSS.escape(target.name)}"]`);
                if (errNode) {
                    errNode.textContent = '';
                    errNode.classList.add('hidden');
                }
            }
        });
    }

    const errorNodes = form.querySelectorAll('[data-error-for]');
    for (const node of errorNodes) {
        node.textContent = '';
        node.classList.add('hidden');
    }

    const invalidInputs = form.querySelectorAll('[aria-invalid="true"]');
    for (const input of invalidInputs) {
        input.removeAttribute('aria-invalid');
        input.classList.remove('border-danger', 'focus:ring-danger');
    }

    const formAlert = form.querySelector('[data-form-general-error]');
    if (formAlert) {
        formAlert.textContent = '';
        formAlert.classList.add('hidden');
    }
}

/**
 * Display field-level and general validation errors inside a form without clearing user input.
 *
 * @param {HTMLFormElement} form
 * @param {Record<string, string[]|string>} errors
 * @param {string} [generalMessage]
 */
export function showFormErrors(form, errors = {}, generalMessage = '') {
    if (!form) {
        return;
    }

    clearFormErrors(form);

    let firstInvalidInput = null;
    let hasFieldErrorRendered = false;

    for (const [field, messages] of Object.entries(errors || {})) {
        const messageText = Array.isArray(messages) ? messages[0] : String(messages || '');
        if (!messageText) {
            continue;
        }

        const errorNode = form.querySelector(`[data-error-for="${CSS.escape(field)}"]`);
        if (errorNode) {
            errorNode.textContent = messageText;
            errorNode.classList.remove('hidden');
            hasFieldErrorRendered = true;
        }

        const inputNode = form.querySelector(`[name="${CSS.escape(field)}"]`);
        if (inputNode) {
            inputNode.setAttribute('aria-invalid', 'true');
            inputNode.classList.add('border-danger', 'focus:ring-danger');
            if (!firstInvalidInput) {
                firstInvalidInput = inputNode;
            }
        }
    }

    const formAlert = form.querySelector('[data-form-general-error]');
    if (formAlert && (generalMessage && (!hasFieldErrorRendered || Object.keys(errors || {}).length === 0))) {
        formAlert.textContent = generalMessage;
        formAlert.classList.remove('hidden');
    }

    if (firstInvalidInput && typeof firstInvalidInput.focus === 'function') {
        firstInvalidInput.focus();
    }
}

/**
 * Render an accessible toast notification banner at the top-right of the viewport.
 *
 * @param {string} message
 * @param {'success'|'error'|'warning'|'info'} [type]
 */
export function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = createElement('div', {
            className: 'fixed top-4 right-4 z-50 flex flex-col gap-2 max-w-md w-full pointer-events-none px-4 sm:px-0',
            attrs: {
                id: 'toast-container',
                role: 'status',
                'aria-live': 'polite',
            },
        });
        document.body.appendChild(container);
    }

    const styles = {
        success: 'bg-surface border-l-4 border-l-success border border-border-subtle text-text-primary',
        error: 'bg-surface border-l-4 border-l-danger border border-border-subtle text-text-primary',
        warning: 'bg-surface border-l-4 border-l-warning border border-border-subtle text-text-primary',
        info: 'bg-surface border-l-4 border-l-accent border border-border-subtle text-text-primary',
    }[type] || 'bg-surface border-l-4 border-l-accent border border-border-subtle text-text-primary';

    const badgeText = {
        success: 'Success',
        error: 'Error',
        warning: 'Notice',
        info: 'Info',
    }[type] || 'Notice';

    const badgeColor = {
        success: 'text-success',
        error: 'text-danger',
        warning: 'text-warning',
        info: 'text-accent',
    }[type] || 'text-accent';

    const toast = createElement('div', {
        className: `pointer-events-auto rounded-lg shadow-lg p-4 flex items-start justify-between gap-3 transition-all duration-200 ${styles}`,
    });

    const content = createElement('div', { className: 'text-sm' });
    const title = createElement('p', {
        className: `font-semibold text-xs uppercase tracking-wider mb-0.5 ${badgeColor}`,
        text: badgeText,
    });
    const body = createElement('p', {
        className: 'text-sm/snug text-text-primary',
        text: message,
    });
    content.append(title, body);

    const closeBtn = createElement('button', {
        className: 'text-text-secondary hover:text-text-primary text-sm font-medium px-1.5 py-0.5 rounded focus:outline-none focus:ring-2 focus:ring-accent',
        text: '✕',
        attrs: {
            type: 'button',
            'aria-label': 'Dismiss notification',
        },
    });

    const removeToast = () => {
        if (toast.parentNode) {
            toast.parentNode.removeChild(toast);
        }
    };

    closeBtn.addEventListener('click', removeToast);
    toast.append(content, closeBtn);
    container.appendChild(toast);

    window.setTimeout(removeToast, 5000);
}

/**
 * Show an accessible confirmation dialog using a native <dialog> element.
 *
 * @param {Object} options
 * @param {string} options.title
 * @param {string} options.message
 * @param {string} [options.confirmText]
 * @param {string} [options.cancelText]
 * @param {'danger'|'primary'} [options.variant]
 * @returns {Promise<boolean>}
 */
export function confirmAction({
    title,
    message,
    confirmText = 'Confirm',
    cancelText = 'Cancel',
    variant = 'danger',
}) {
    return new Promise((resolve) => {
        let dialog = document.getElementById('global-confirm-dialog');
        if (dialog) {
            dialog.remove();
        }

        dialog = createElement('dialog', {
            className: 'm-auto rounded-xl border border-border-subtle bg-surface p-0 shadow-xl max-w-md w-[calc(100%-2rem)] text-text-primary',
            attrs: {
                id: 'global-confirm-dialog',
                'aria-labelledby': 'confirm-dialog-title',
                'aria-describedby': 'confirm-dialog-description',
            },
        });

        const wrapper = createElement('div', { className: 'p-6' });
        const heading = createElement('h3', {
            className: 'text-lg font-semibold text-text-primary',
            text: title,
            attrs: { id: 'confirm-dialog-title' },
        });
        const desc = createElement('p', {
            className: 'mt-2 text-sm/relaxed text-text-secondary',
            text: message,
            attrs: { id: 'confirm-dialog-description' },
        });

        const actions = createElement('div', {
            className: 'mt-6 flex items-center justify-end gap-3',
        });

        const cancelBtn = createElement('button', {
            className: 'px-4 py-2 rounded-lg border border-border-subtle bg-surface text-sm font-medium text-text-primary hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent',
            text: cancelText,
            attrs: { type: 'button' },
        });

        const confirmBtnClasses =
            variant === 'danger'
                ? 'bg-danger hover:bg-red-800 focus:ring-danger'
                : 'bg-accent hover:bg-accent-hover focus:ring-accent';

        const confirmBtn = createElement('button', {
            className: `px-4 py-2 rounded-lg text-sm font-medium text-white focus:outline-none focus:ring-2 ${confirmBtnClasses}`,
            text: confirmText,
            attrs: { type: 'button' },
        });

        let settled = false;
        const finish = (result) => {
            if (settled) {
                return;
            }
            settled = true;
            if (dialog.open) {
                dialog.close();
            }
            dialog.remove();
            resolve(result);
        };

        cancelBtn.addEventListener('click', () => finish(false));
        confirmBtn.addEventListener('click', () => finish(true));
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            finish(false);
        });

        actions.append(cancelBtn, confirmBtn);
        wrapper.append(heading, desc, actions);
        dialog.appendChild(wrapper);
        document.body.appendChild(dialog);

        dialog.showModal();
        cancelBtn.focus();
    });
}

/**
 * Render pagination controls into a container element using the API's pagination meta object.
 *
 * @param {HTMLElement} container
 * @param {{ current_page: number, last_page: number, from: number|null, to: number|null, total: number }} meta
 * @param {(targetPage: number) => void} onPageSelect
 */
export function renderPagination(container, meta, onPageSelect) {
    if (!container) {
        return;
    }
    container.replaceChildren();

    const total = Number(meta?.total || 0);
    const currentPage = Number(meta?.current_page || 1);
    const lastPage = Number(meta?.last_page || 1);
    const from = meta?.from ?? (total > 0 ? 1 : 0);
    const to = meta?.to ?? total;

    if (total === 0) {
        return;
    }

    const bar = createElement('div', {
        className: 'flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border-subtle bg-surface text-sm',
    });

    const summary = createElement('p', {
        className: 'text-text-secondary text-xs sm:text-sm',
        text: `Showing ${from} to ${to} of ${total} records (Page ${currentPage} of ${lastPage})`,
    });

    const controls = createElement('div', {
        className: 'flex items-center gap-2',
    });

    const prevBtn = createElement('button', {
        className: `px-3 py-1.5 rounded-lg border border-border-subtle text-xs font-medium ${
            currentPage <= 1
                ? 'bg-slate-50 text-slate-400 cursor-not-allowed'
                : 'bg-surface text-text-primary hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent'
        }`,
        text: 'Previous',
        attrs: {
            type: 'button',
            ...(currentPage <= 1 ? { disabled: 'disabled' } : {}),
        },
    });

    if (currentPage > 1) {
        prevBtn.addEventListener('click', () => onPageSelect(currentPage - 1));
    }

    const nextBtn = createElement('button', {
        className: `px-3 py-1.5 rounded-lg border border-border-subtle text-xs font-medium ${
            currentPage >= lastPage
                ? 'bg-slate-50 text-slate-400 cursor-not-allowed'
                : 'bg-surface text-text-primary hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-accent'
        }`,
        text: 'Next',
        attrs: {
            type: 'button',
            ...(currentPage >= lastPage ? { disabled: 'disabled' } : {}),
        },
    });

    if (currentPage < lastPage) {
        nextBtn.addEventListener('click', () => onPageSelect(currentPage + 1));
    }

    controls.append(prevBtn, nextBtn);
    bar.append(summary, controls);
    container.appendChild(bar);
}

/**
 * Wire up mobile navigation toggle button for responsive header navigation.
 */
export function initMobileNav() {
    const toggleBtn = document.getElementById('mobile-nav-toggle');
    const mobileMenu = document.getElementById('mobile-nav-menu');

    if (!toggleBtn || !mobileMenu) {
        return;
    }

    toggleBtn.addEventListener('click', () => {
        const isHidden = mobileMenu.classList.contains('hidden');
        if (isHidden) {
            mobileMenu.classList.remove('hidden');
            toggleBtn.setAttribute('aria-expanded', 'true');
        } else {
            mobileMenu.classList.add('hidden');
            toggleBtn.setAttribute('aria-expanded', 'false');
        }
    });
}

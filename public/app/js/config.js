/**
 * Centralized Frontend Configuration
 * Single source of truth for API endpoints and validation constraints.
 */
export const API_BASE_URL = '/api/v1';

export const MAX_UPLOAD_BYTES = 2 * 1024 * 1024; // 2 MB
export const ALLOWED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'svg'];
export const ALLOWED_IMAGE_MIMES = [
    'image/jpeg',
    'image/png',
    'image/svg+xml',
];

export const INVOICE_STATUSES = ['draft', 'sent', 'paid'];
export const DEFAULT_PER_PAGE = 10;
export const MAX_PER_PAGE = 100;

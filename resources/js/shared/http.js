import $ from 'jquery';

/**
 * jQuery AJAX defaults shared by the storefront and the back office:
 * CSRF token on every request, JSON expected, and one place that understands
 * the server's response envelope { success, message, data, errors, code }.
 */
export function setupAjax() {
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    });
}

/**
 * Extract a readable message from a failed jqXHR.
 * Validation errors (422) return the first field message.
 */
export function errorMessage(xhr, fallback = 'Đã có lỗi xảy ra. Vui lòng thử lại.') {
    const body = xhr && xhr.responseJSON;

    if (!body) {
        return fallback;
    }

    if (body.errors && typeof body.errors === 'object') {
        const first = Object.values(body.errors)[0];

        if (Array.isArray(first) && first.length) {
            return first[0];
        }
    }

    return body.message || fallback;
}

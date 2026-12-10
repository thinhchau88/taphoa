/**
 * Client-side formatting that matches the server (@money, @datetime).
 * The server sends amounts as integers (whole đồng) and times as ISO-8601 UTC.
 */

// The layouts publish these values in <meta name="shop-config"> (no inline script needed).
function readConfig() {
    const meta = document.querySelector('meta[name="shop-config"]');

    try {
        return meta ? JSON.parse(meta.content) : {};
    } catch {
        return {};
    }
}

const config = readConfig();
const locale = config.locale || 'vi-VN';
const timeZone = config.displayTimezone || 'Asia/Ho_Chi_Minh';
const currencySymbol = config.currencySymbol || '₫';

/** 1234567 -> "1.234.567 ₫" */
export function formatMoney(amount, withSymbol = true) {
    const number = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(Number(amount) || 0);

    return withSymbol ? `${number} ${currencySymbol}` : number;
}

/** "2026-12-05T02:30:00Z" -> "05/12/2026 09:30" in the shop's time zone */
export function formatDateTime(isoUtc) {
    if (!isoUtc) {
        return '';
    }

    return new Intl.DateTimeFormat(locale, {
        timeZone,
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    })
        .format(new Date(isoUtc))
        .replace(',', '');
}

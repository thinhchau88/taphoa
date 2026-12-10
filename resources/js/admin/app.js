import $ from 'jquery';
// Tabler's bundle includes Bootstrap's JavaScript (modals, dropdowns, collapse).
import '@tabler/core/dist/js/tabler.min.js';
import { setupAjax } from '../shared/http';
import { formatMoney, formatDateTime } from '../shared/format';

window.$ = window.jQuery = $;
window.shop = { formatMoney, formatDateTime };

setupAjax();

$(function () {
    // Confirmation for destructive actions: <form data-confirm="Bạn chắc chắn?">
    $(document).on('submit', 'form[data-confirm]', function (event) {
        if (!window.confirm($(this).data('confirm'))) {
            event.preventDefault();
        }
    });
});

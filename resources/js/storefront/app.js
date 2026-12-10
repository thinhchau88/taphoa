import $ from 'jquery';
import { setupAjax } from '../shared/http';
import { formatMoney, formatDateTime } from '../shared/format';

// jQuery is the project's DOM library; expose it for inline page scripts.
window.$ = window.jQuery = $;
window.shop = { formatMoney, formatDateTime };

setupAjax();

$(function () {
    const $body = $('body');

    // ----- Modal component: <x-storefront.modal id="..."> -----
    function openModal($modal) {
        $modal.addClass('is-open').attr('aria-hidden', 'false');
        $body.addClass('has-modal');
        $modal.find('[autofocus], input, button').filter(':visible').first().trigger('focus');
    }

    function closeModal($modal) {
        $modal.removeClass('is-open').attr('aria-hidden', 'true');

        if (!$('.modal.is-open').length) {
            $body.removeClass('has-modal');
        }
    }

    $(document).on('click', '[data-modal-open]', function (event) {
        event.preventDefault();
        openModal($('#' + $(this).data('modal-open')));
    });

    $(document).on('click', '[data-modal-close], .modal__backdrop', function () {
        closeModal($(this).closest('.modal'));
    });

    $(document).on('keydown', function (event) {
        if (event.key === 'Escape') {
            $('.modal.is-open').each(function () {
                closeModal($(this));
            });
        }
    });

    // ----- Dismissible alerts -----
    $(document).on('click', '[data-alert-close]', function () {
        $(this).closest('.alert').remove();
    });

    // ----- Mobile navigation -----
    $('[data-nav-toggle]').on('click', function () {
        const open = $('.nav').toggleClass('is-open').hasClass('is-open');
        $(this).attr('aria-expanded', String(open));
    });
});

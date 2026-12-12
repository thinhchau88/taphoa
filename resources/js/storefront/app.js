import $ from 'jquery';
import { setupAjax } from '../shared/http';
import { formatMoney, formatDateTime } from '../shared/format';

// jQuery is the project's DOM library; expose it for inline page scripts.
window.$ = window.jQuery = $;
window.shop = { formatMoney, formatDateTime };

setupAjax();

$(function () {
    const $body = $('body');

    // ----- Toast helper (non-intrusive feedback for AJAX cart errors/actions) -----
    function showToast(message, type = 'info') {
        const $stack = $('[data-toast-stack]');
        if (!$stack.length || !message) return;

        const $toast = $('<div>', {
            class: `toast toast--${type}`,
            role: 'status',
            text: message,
        });

        $stack.append($toast);
        window.setTimeout(function () {
            $toast.addClass('is-leaving');
            window.setTimeout(function () {
                $toast.remove();
            }, 220);
        }, 3600);
    }

    function extractErrorMessage(xhr, fallback) {
        if (xhr && xhr.responseJSON) {
            if (typeof xhr.responseJSON.message === 'string' && xhr.responseJSON.message !== '') {
                return xhr.responseJSON.message;
            }
            if (xhr.responseJSON.errors) {
                const firstKey = Object.keys(xhr.responseJSON.errors)[0];
                if (firstKey && Array.isArray(xhr.responseJSON.errors[firstKey])) {
                    return xhr.responseJSON.errors[firstKey][0];
                }
            }
        }
        return fallback;
    }

    // ----- Modal component: <x-storefront.modal id="..."> -----
    function openModal($modal) {
        $modal.addClass('is-open').attr('aria-hidden', 'false');
        $body.addClass('has-modal');
        $modal.find('[autofocus], input, button').filter(':visible').first().trigger('focus');
    }

    function closeModal($modal) {
        $modal.removeClass('is-open').attr('aria-hidden', 'true');

        if (!$('.modal.is-open').length && !$('.mini-cart.is-open').length) {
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

    // ----- Dismissible alerts -----
    $(document).on('click', '[data-alert-close]', function () {
        $(this).closest('.alert').remove();
    });

    // ----- Mobile navigation -----
    $('[data-nav-toggle]').on('click', function () {
        const open = $('.nav').toggleClass('is-open').hasClass('is-open');
        $(this).attr('aria-expanded', String(open));
    });

    // ----- Header Mini Cart Drawer (Phase C) -----
    const $miniCart = $('[data-mini-cart]');
    const $miniCartBody = $('[data-mini-cart-body]');
    const miniCartUrl = $miniCart.attr('data-mini-cart-url') || '';

    function syncCartChrome(res) {
        if (!res || !res.data) return;
        const totalQty = typeof res.data.totalQuantity === 'number' ? res.data.totalQuantity : 0;
        const subtotalFmt = res.data.subtotal_formatted || '0 ₫';

        $('[data-cart-count]').text(String(totalQty));
        $('[data-mini-cart-count]').text(String(totalQty));
        $('[data-cart-total]').text(subtotalFmt);

        if (typeof res.html === 'string') {
            $miniCartBody.html(res.html);
        }
    }

    function openMiniCart(shouldFetch = true) {
        if (!$miniCart.length) return;
        $miniCart.addClass('is-open').attr('aria-hidden', 'false');
        $('[data-mini-cart-trigger]').attr('aria-expanded', 'true');
        $body.addClass('has-modal');

        if (shouldFetch && miniCartUrl) {
            fetchMiniCart();
        }
    }

    function closeMiniCart() {
        if (!$miniCart.length) return;
        $miniCart.removeClass('is-open').attr('aria-hidden', 'true');
        $('[data-mini-cart-trigger]').attr('aria-expanded', 'false');
        if (!$('.modal.is-open').length) {
            $body.removeClass('has-modal');
        }
    }

    function fetchMiniCart() {
        if (!miniCartUrl) return;
        $miniCart.addClass('is-loading');
        $.ajax({
            url: miniCartUrl,
            method: 'GET',
            dataType: 'json',
            headers: { Accept: 'application/json' },
        })
            .done(function (res) {
                syncCartChrome(res);
            })
            .fail(function (xhr) {
                showToast(extractErrorMessage(xhr, 'Không thể tải giỏ hàng lúc này.'), 'error');
            })
            .always(function () {
                $miniCart.removeClass('is-loading');
            });
    }

    $(document).on('click', '[data-mini-cart-trigger]', function (event) {
        if (!$miniCart.length) return;
        event.preventDefault();
        openMiniCart(true);
    });

    $(document).on('click', '[data-mini-cart-close]', function () {
        closeMiniCart();
    });

    $(document).on('keydown', function (event) {
        if (event.key === 'Escape') {
            $('.modal.is-open').each(function () {
                closeModal($(this));
            });
            if ($miniCart.hasClass('is-open')) {
                closeMiniCart();
            }
        }
    });

    // Hydrate header VND subtotal on load when cart already has items (keeps SSR O(1) queries).
    if (miniCartUrl) {
        const initialCount = parseInt($('[data-cart-count]').first().text() || '0', 10);
        const initialTotalText = ($('[data-cart-total]').first().text() || '').trim();
        if (initialCount > 0 && initialTotalText.indexOf('₫') === -1) {
            $.ajax({
                url: miniCartUrl,
                method: 'GET',
                dataType: 'json',
                headers: { Accept: 'application/json' },
            }).done(function (res) {
                syncCartChrome(res);
            });
        }
    }

    // AJAX Add-to-Cart on product cards & product detail
    $(document).on('submit', 'form.js-add-to-cart', function (event) {
        if (!$miniCart.length) return;
        event.preventDefault();

        const $form = $(this);
        const $submit = $form.find('[type="submit"]');
        $submit.prop('disabled', true);

        $.ajax({
            url: $form.attr('action'),
            method: ($form.attr('method') || 'POST').toUpperCase(),
            data: $form.serialize(),
            dataType: 'json',
            headers: { Accept: 'application/json' },
        })
            .done(function (res) {
                syncCartChrome(res);
                openMiniCart(false);
            })
            .fail(function (xhr) {
                showToast(extractErrorMessage(xhr, 'Không thể thêm sản phẩm vào giỏ hàng.'), 'error');
            })
            .always(function () {
                $submit.prop('disabled', false);
            });
    });

    // AJAX quantity update inside Mini Cart drawer
    $(document).on('click', '[data-mini-cart-qty]', function () {
        const $btn = $(this);
        const url = $btn.attr('data-url');
        const qty = parseInt($btn.attr('data-qty') || '0', 10);
        if (!url) return;

        $miniCart.addClass('is-loading');
        $.ajax({
            url,
            method: 'PATCH',
            data: { quantity: qty },
            dataType: 'json',
            headers: { Accept: 'application/json' },
        })
            .done(function (res) {
                syncCartChrome(res);
            })
            .fail(function (xhr) {
                showToast(extractErrorMessage(xhr, 'Không thể cập nhật số lượng.'), 'error');
            })
            .always(function () {
                $miniCart.removeClass('is-loading');
            });
    });

    // AJAX remove item inside Mini Cart drawer
    $(document).on('click', '[data-mini-cart-remove]', function () {
        const $btn = $(this);
        const url = $btn.attr('data-url');
        if (!url) return;

        $miniCart.addClass('is-loading');
        $.ajax({
            url,
            method: 'DELETE',
            dataType: 'json',
            headers: { Accept: 'application/json' },
        })
            .done(function (res) {
                syncCartChrome(res);
            })
            .fail(function (xhr) {
                showToast(extractErrorMessage(xhr, 'Không thể xóa sản phẩm khỏi giỏ hàng.'), 'error');
            })
            .always(function () {
                $miniCart.removeClass('is-loading');
            });
    });

    // ----- Quantity stepper (- 1 +) on Product Detail & Cart Page -----
    $(document).on('click', '[data-qty-dec], [data-qty-inc]', function () {
        const $btn = $(this);
        const $stepper = $btn.closest('[data-qty-stepper]');
        const $input = $stepper.find('input[type="number"]');
        if (!$input.length) return;

        const min = parseInt($input.attr('min') || '1', 10);
        const maxAttr = $input.attr('max');
        const max = maxAttr !== undefined && maxAttr !== '' ? parseInt(maxAttr, 10) : Infinity;
        let current = parseInt($input.val() || String(min), 10);
        if (Number.isNaN(current)) current = min;

        const next = $btn.is('[data-qty-inc]')
            ? Math.min(max, current + 1)
            : Math.max(min, current - 1);

        if (next !== current) {
            $input.val(String(next));
            if ($stepper.attr('data-auto-submit') === 'true') {
                $stepper.closest('form').trigger('submit');
            }
        }
    });

    $(document).on('change', '[data-qty-stepper][data-auto-submit="true"] input[type="number"]', function () {
        $(this).closest('form').trigger('submit');
    });

    // ----- Product Detail Multi-Image Gallery Switcher (Phase E) -----
    $(document).on('click', '[data-gallery-thumb]', function () {
        const $thumb = $(this);
        const $gallery = $thumb.closest('[data-product-gallery]');
        const $main = $gallery.find('[data-gallery-main]');
        const nextSrc = $thumb.attr('data-src');
        const nextAlt = $thumb.attr('data-alt') || '';
        if (!$main.length || !nextSrc) return;

        $main.attr('src', nextSrc).attr('alt', nextAlt);
        $gallery.find('[data-gallery-thumb]')
            .removeClass('is-active')
            .attr('aria-current', 'false');
        $thumb.addClass('is-active').attr('aria-current', 'true');
    });

    // ----- Product Detail Tabs (File 5) -----
    $(document).on('click', '[data-product-tab]', function () {
        const $btn = $(this);
        const key = $btn.attr('data-product-tab');
        const $tabs = $btn.closest('[data-product-tabs]');
        if (!key || !$tabs.length) return;

        $tabs.find('[data-product-tab]')
            .removeClass('is-active')
            .attr('aria-selected', 'false');
        $btn.addClass('is-active').attr('aria-selected', 'true');

        $tabs.find('[data-product-tab-panel]').each(function () {
            const $panel = $(this);
            const match = $panel.attr('data-product-tab-panel') === key;
            $panel.toggleClass('is-active', match).prop('hidden', !match);
        });
    });

    // ----- Related Products Horizontal Slider (Phase H) -----
    $('[data-related-slider]').each(function () {
        const $slider = $(this);
        const $track = $slider.find('[data-related-track]');
        const trackEl = $track.get(0);
        if (!trackEl) return;

        const $prev = $slider.find('[data-related-prev]');
        const $next = $slider.find('[data-related-next]');

        function scrollStep(direction) {
            const step = Math.max(260, Math.floor(trackEl.clientWidth * 0.8));
            trackEl.scrollBy({ left: direction * step, behavior: 'smooth' });
        }

        function syncArrows() {
            const maxScroll = Math.max(0, trackEl.scrollWidth - trackEl.clientWidth - 2);
            $prev.prop('disabled', trackEl.scrollLeft <= 2);
            $next.prop('disabled', trackEl.scrollLeft >= maxScroll);
        }

        $prev.on('click', function () {
            scrollStep(-1);
        });
        $next.on('click', function () {
            scrollStep(1);
        });
        $track.on('scroll', syncArrows);
        $(window).on('resize', syncArrows);
        syncArrows();
    });

    // ----- Wishlist Heart Toggle (Phase F, CSRF-protected AJAX) -----
    $(document).on('click', '[data-wishlist-toggle]', function (event) {
        event.preventDefault();
        const $btn = $(this);
        const productId = $btn.attr('data-wishlist-toggle');
        const url = $btn.attr('data-wishlist-url');
        if (!productId || !url || $btn.prop('disabled')) return;

        $btn.prop('disabled', true);
        $.ajax({
            url,
            method: 'POST',
            dataType: 'json',
            headers: { Accept: 'application/json' },
        })
            .done(function (res) {
                if (!res || !res.ok) return;
                const active = Boolean(res.wishlisted);
                if (typeof res.count === 'number') {
                    $('[data-wishlist-count]').text(String(res.count));
                }

                // Sync every toggle button for the same product on the current page.
                $(`[data-wishlist-toggle="${productId}"]`).each(function () {
                    const $el = $(this);
                    $el.toggleClass('is-active', active).attr('aria-pressed', String(active));
                    const $icon = $el.find('i.ti');
                    $icon.toggleClass('ti-heart-filled', active).toggleClass('ti-heart', !active);
                    const $label = $el.find('[data-wishlist-label]');
                    if ($label.length) {
                        $label.text(active ? 'Đã lưu yêu thích' : 'Thêm vào yêu thích');
                    } else {
                        $el.attr('aria-label', active ? 'Bỏ yêu thích' : 'Thêm vào yêu thích');
                    }
                });

                if (!active) {
                    const $wishlistCell = $(`[data-wishlist-item="${productId}"]`);
                    if ($wishlistCell.length) {
                        $wishlistCell.remove();
                        if (!$('[data-wishlist-item]').length) {
                            window.location.reload();
                        }
                    }
                }

                if (res.message) {
                    showToast(res.message, 'success');
                }
            })
            .fail(function (xhr) {
                showToast(extractErrorMessage(xhr, 'Không thể cập nhật danh sách yêu thích.'), 'error');
            })
            .always(function () {
                $btn.prop('disabled', false);
            });
    });

    // ----- Visual-only Product Discount Countdowns (Phase D; only when ends_at is set) -----
    $('[data-countdown-end]').each(function () {
        const $el = $(this);
        const endIso = $el.attr('data-countdown-end');
        if (!endIso) {
            $el.remove();
            return;
        }
        const targetMs = Date.parse(endIso);
        if (Number.isNaN(targetMs)) {
            $el.remove();
            return;
        }

        function pad(n) {
            return n < 10 ? '0' + n : String(n);
        }

        let timerId = null;
        function render() {
            const diffSec = Math.floor((targetMs - Date.now()) / 1000);
            if (diffSec <= 0) {
                $el.empty().hide();
                if (timerId !== null) {
                    window.clearInterval(timerId);
                    timerId = null;
                }
                return;
            }
            const days = Math.floor(diffSec / 86400);
            const hours = Math.floor((diffSec % 86400) / 3600);
            const mins = Math.floor((diffSec % 3600) / 60);
            const secs = diffSec % 60;
            const clock = `${pad(hours)}:${pad(mins)}:${pad(secs)}`;
            $el.text(days > 0 ? `Còn ${days} ngày ${clock}` : `Còn ${clock}`);
        }

        render();
        if (targetMs > Date.now()) {
            timerId = window.setInterval(render, 1000);
        }
    });

    // ----- Homepage Hero Slider (10s autoslide, smooth transition, pause on interaction) -----
    $('[data-hero-slider]').each(function () {
        const $slider = $(this);
        const $slides = $slider.find('.hero-slider__slide');
        const $dots = $slider.find('[data-slider-dot]');
        const total = $slides.length;
        if (total <= 1) return;

        const intervalMs = Math.max(1000, parseInt($slider.attr('data-autoslide-ms') || '10000', 10));
        let current = 0;
        let timer = null;

        function goTo(index) {
            current = ((index % total) + total) % total;
            $slides.each(function (i) {
                const active = i === current;
                $(this).toggleClass('is-active', active).attr('aria-hidden', String(!active));
            });
            $dots.each(function (i) {
                const active = i === current;
                $(this).toggleClass('is-active', active).attr('aria-selected', String(active));
            });
        }

        function startTimer() {
            stopTimer();
            timer = window.setInterval(function () {
                goTo(current + 1);
            }, intervalMs);
        }

        function stopTimer() {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        $slider.find('[data-slider-prev]').on('click', function () {
            goTo(current - 1);
            startTimer();
        });

        $slider.find('[data-slider-next]').on('click', function () {
            goTo(current + 1);
            startTimer();
        });

        $dots.on('click', function () {
            goTo(parseInt($(this).attr('data-slider-dot') || '0', 10));
            startTimer();
        });

        $slider.on('mouseenter focusin', stopTimer);
        $slider.on('mouseleave focusout', startTimer);

        startTimer();
    });
});

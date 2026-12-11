<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Payment\Contracts\PaymentProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

final class OrderTrackingController extends Controller
{
    public function __construct(
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
    ) {}

    public function track(Request $request): View
    {
        $code = trim($request->string('code')->toString());
        $phone = trim($request->string('phone')->toString());
        $order = null;
        $orderPayments = [];
        $notFound = false;

        // Order codes are sequential and guessable, so the code alone never reveals an order:
        // the phone on the order is the second factor, and failed lookups are rate limited.
        if ($code !== '' || $phone !== '') {
            $limiterKey = 'order-track:'.$request->ip();
            $found = null;

            if ($code !== '' && $phone !== '' && ! RateLimiter::tooManyAttempts($limiterKey, 8)) {
                $found = $this->orders->findByCode($code);
                $normalized = $this->digits($phone);
                $matches = $found !== null && $normalized !== '' && (
                    $this->digits((string) $found->customerPhone) === $normalized
                    || $this->digits((string) $found->deliveryPhone) === $normalized
                );
                $found = $matches ? $found : null;

                if ($found === null) {
                    RateLimiter::hit($limiterKey, 300);
                }
            }

            if ($found !== null) {
                $order = $found;
                $orderPayments = $this->payments->listPayments(['order_id' => $order->id]);
            } else {
                $notFound = true;
            }
        }

        return view('storefront.orders.track', [
            'code' => $code,
            'phone' => $phone,
            'order' => $order,
            'orderPayments' => $orderPayments,
            'notFound' => $notFound,
        ]);
    }

    /** Digits only, with the +84 / 84 country prefix folded to a leading 0. */
    private function digits(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        return str_starts_with($digits, '84') ? '0'.substr($digits, 2) : $digits;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Payment\Contracts\PaymentProcessor;
use Illuminate\Http\Request;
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

        if ($code !== '') {
            $found = $this->orders->findByCode($code);
            if ($found !== null && ($phone === '' || $found->customerPhone === $phone || $found->deliveryPhone === $phone)) {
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
}

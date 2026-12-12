<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Cart\DTOs\CartData;
use App\Modules\Cart\DTOs\CartItemData;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class CartController extends Controller
{
    public function __construct(
        private readonly CartServiceContract $carts,
        private readonly SettingReader $settings,
    ) {}

    public function index(Request $request): View
    {
        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->getCart($cid !== null ? (int) $cid : null, $this->existingGuestToken($request));
        $freeShipping = $this->freeShippingProgress($cart->subtotal);
        $flatShipping = Money::fromDecimal($this->settings->string('shipping.flat_fee', '0'));

        return view('storefront.cart.index', [
            'cart' => $cart,
            'freeShipping' => $freeShipping,
            'flatShippingFee' => $flatShipping,
            'headerCartSubtotal' => Money::fromDecimal($cart->subtotal)->format(),
        ]);
    }

    public function mini(Request $request): JsonResponse
    {
        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->getCart($cid !== null ? (int) $cid : null, $this->existingGuestToken($request));

        return $this->miniJsonResponse($cart);
    }

    public function addItem(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'variant_unit_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->addItem(
            customerId: $cid !== null ? (int) $cid : null,
            sessionId: $this->guestToken($request),
            variantUnitId: (int) $data['variant_unit_id'],
            quantity: (int) ($data['quantity'] ?? 1),
        );

        if ($request->expectsJson()) {
            return $this->miniJsonResponse($cart, 'Đã thêm sản phẩm vào giỏ hàng.');
        }

        return redirect()->route('cart.index')->with('success', 'Đã thêm sản phẩm vào giỏ hàng.');
    }

    public function updateItem(Request $request, int $variantUnitId): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
        ]);

        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->updateItem(
            customerId: $cid !== null ? (int) $cid : null,
            sessionId: $this->guestToken($request),
            variantUnitId: $variantUnitId,
            quantity: (int) $data['quantity'],
        );

        if ($request->expectsJson()) {
            return $this->miniJsonResponse($cart, 'Đã cập nhật giỏ hàng.');
        }

        return redirect()->route('cart.index')->with('success', 'Đã cập nhật giỏ hàng.');
    }

    public function removeItem(Request $request, int $variantUnitId): JsonResponse|RedirectResponse
    {
        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->removeItem(
            customerId: $cid !== null ? (int) $cid : null,
            sessionId: $this->guestToken($request),
            variantUnitId: $variantUnitId,
        );

        if ($request->expectsJson()) {
            return $this->miniJsonResponse($cart, 'Đã xóa sản phẩm khỏi giỏ hàng.');
        }

        return redirect()->route('cart.index')->with('success', 'Đã xóa sản phẩm khỏi giỏ hàng.');
    }

    public function clear(Request $request): JsonResponse|RedirectResponse
    {
        $cid = Auth::guard('customer')->id();
        $cart = $this->carts->clear(
            customerId: $cid !== null ? (int) $cid : null,
            sessionId: $this->guestToken($request),
        );

        if ($request->expectsJson()) {
            return $this->miniJsonResponse($cart, 'Đã xóa toàn bộ giỏ hàng.');
        }

        return redirect()->route('cart.index')->with('success', 'Đã xóa toàn bộ giỏ hàng.');
    }

    private function miniJsonResponse(CartData $cart, ?string $message = null): JsonResponse
    {
        $freeShipping = $this->freeShippingProgress($cart->subtotal);
        $subtotalMoney = Money::fromDecimal($cart->subtotal);
        $grossSubtotalMoney = Money::fromDecimal($cart->itemsGrossSubtotal ?? $cart->subtotal);
        $productDiscountMoney = Money::fromDecimal($cart->productDiscountTotal);
        $hasUnavailableItems = false;

        $serializedItems = array_map(static function (CartItemData $item) use (&$hasUnavailableItems): array {
            if (! $item->isAvailable) {
                $hasUnavailableItems = true;
            }

            return [
                'id' => $item->id,
                'product_id' => $item->productId,
                'variant_id' => $item->variantId,
                'variant_unit_id' => $item->variantUnitId,
                'product_name' => $item->productName,
                'product_slug' => $item->productSlug,
                'product_url' => route('products.show', $item->productSlug),
                'variant_name' => $item->variantName,
                'sku' => $item->sku,
                'unit_name' => $item->unitName,
                'image_url' => $item->imageUrl,
                'quantity' => $item->quantity,
                'available_quantity' => $item->availableQuantity,
                'is_available' => $item->isAvailable,
                'unit_price' => $item->unitPrice,
                'unit_price_formatted' => Money::fromDecimal($item->unitPrice)->format(),
                'original_unit_price' => $item->originalUnitPrice,
                'original_unit_price_formatted' => $item->originalUnitPrice !== null ? Money::fromDecimal($item->originalUnitPrice)->format() : null,
                'product_discount_amount' => $item->productDiscountAmount,
                'discount_label' => $item->discountLabel,
                'discount_ends_at_iso' => $item->discountEndsAtIso,
                'line_total' => $item->lineTotal,
                'line_total_formatted' => Money::fromDecimal($item->lineTotal)->format(),
                'update_url' => route('cart.items.update', $item->variantUnitId),
                'remove_url' => route('cart.items.remove', $item->variantUnitId),
            ];
        }, $cart->items);

        $html = view('storefront.partials.mini-cart-body', [
            'cart' => $cart,
            'freeShipping' => $freeShipping,
            'hasUnavailableItems' => $hasUnavailableItems,
        ])->render();

        return response()->json([
            'ok' => true,
            'message' => $message,
            'data' => [
                'cartId' => $cart->cartId,
                'itemCount' => $cart->itemCount,
                'totalQuantity' => $cart->totalQuantity,
                'items_gross_subtotal' => $grossSubtotalMoney->toDecimal(),
                'items_gross_subtotal_formatted' => $grossSubtotalMoney->format(),
                'product_discount_total' => $productDiscountMoney->toDecimal(),
                'product_discount_total_formatted' => $productDiscountMoney->format(),
                'subtotal' => $cart->subtotal,
                'subtotal_formatted' => $subtotalMoney->format(),
                'has_unavailable_items' => $hasUnavailableItems,
                'unavailable_notices' => $cart->unavailableNotices,
                'free_shipping' => $freeShipping,
                'items' => $serializedItems,
            ],
            'html' => $html,
        ]);
    }

    /**
     * @return array{
     *     enabled: bool,
     *     threshold: int,
     *     threshold_formatted: string,
     *     remaining: int,
     *     remaining_formatted: string,
     *     qualified: bool,
     *     percent: int
     * }
     */
    private function freeShippingProgress(string $subtotal): array
    {
        $rawThreshold = $this->settings->get('shipping.free_threshold');
        if ($rawThreshold === null || trim((string) $rawThreshold) === '') {
            return [
                'enabled' => false,
                'threshold' => 0,
                'threshold_formatted' => Money::zero()->format(),
                'remaining' => 0,
                'remaining_formatted' => Money::zero()->format(),
                'qualified' => false,
                'percent' => 0,
            ];
        }

        $thresholdMoney = Money::fromDecimal((string) $rawThreshold);
        if ($thresholdMoney->amount() <= 0) {
            return [
                'enabled' => false,
                'threshold' => 0,
                'threshold_formatted' => Money::zero()->format(),
                'remaining' => 0,
                'remaining_formatted' => Money::zero()->format(),
                'qualified' => false,
                'percent' => 0,
            ];
        }

        $subtotalMoney = Money::fromDecimal($subtotal);
        $remainingAmount = max(0, $thresholdMoney->amount() - $subtotalMoney->amount());
        $remainingMoney = Money::of($remainingAmount);
        $qualified = $subtotalMoney->amount() > 0 && $remainingAmount === 0;
        $percent = $subtotalMoney->amount() <= 0
            ? 0
            : min(100, max(1, (int) round(($subtotalMoney->amount() / $thresholdMoney->amount()) * 100)));

        return [
            'enabled' => true,
            'threshold' => $thresholdMoney->amount(),
            'threshold_formatted' => $thresholdMoney->format(),
            'remaining' => $remainingAmount,
            'remaining_formatted' => $remainingMoney->format(),
            'qualified' => $qualified,
            'percent' => $percent,
        ];
    }

    private function existingGuestToken(Request $request): ?string
    {
        $token = $request->session()->get('cart_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    private function guestToken(Request $request): string
    {
        $token = $this->existingGuestToken($request);
        if ($token === null) {
            $token = (string) Str::uuid();
            $request->session()->put('cart_token', $token);
        }

        return $token;
    }
}

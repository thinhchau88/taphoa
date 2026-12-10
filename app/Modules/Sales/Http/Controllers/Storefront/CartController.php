<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Cart\Contracts\CartServiceContract;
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
    ) {}

    public function index(Request $request): View
    {
        $cid = Auth::guard('customer')->id();

        return view('storefront.cart.index', [
            'cart' => $this->carts->getCart($cid !== null ? (int) $cid : null, $this->guestToken($request)),
        ]);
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
            return response()->json(['ok' => true, 'data' => $cart]);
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
            return response()->json(['ok' => true, 'data' => $cart]);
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
            return response()->json(['ok' => true, 'data' => $cart]);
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
            return response()->json(['ok' => true, 'data' => $cart]);
        }

        return redirect()->route('cart.index')->with('success', 'Đã xóa toàn bộ giỏ hàng.');
    }

    private function guestToken(Request $request): string
    {
        $token = $request->session()->get('cart_token');
        if (! is_string($token) || $token === '') {
            $token = (string) Str::uuid();
            $request->session()->put('cart_token', $token);
        }

        return $token;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\CustomerAuthService;
use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Customer\Contracts\WishlistContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LoginController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
        private readonly CartServiceContract $carts,
        private readonly WishlistContract $wishlists,
    ) {}

    public function show(): View
    {
        return view('storefront.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $guestToken = (string) ($request->session()->get('cart_token') ?? $request->session()->getId());
        $guestWishlistIds = array_values(array_map('intval', (array) $request->session()->get('wishlist_product_ids', [])));

        $customer = $this->auth->login(
            identifier: (string) $data['identifier'],
            password: (string) $data['password'],
            remember: $request->boolean('remember'),
            request: $request,
        );

        $this->carts->mergeGuestCartIntoCustomer($guestToken, $customer->id);
        $request->session()->forget('cart_token');

        if ($guestWishlistIds !== []) {
            $this->wishlists->mergeGuestIntoCustomer($guestWishlistIds, $customer->id);
            $request->session()->forget('wishlist_product_ids');
        }

        return redirect()->intended(route('account.index'))->with('success', 'Đăng nhập thành công.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->auth->logout($request);

        return redirect()->route('home')->with('success', 'Bạn đã đăng xuất.');
    }
}

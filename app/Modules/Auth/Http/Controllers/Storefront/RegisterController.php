<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Auth\Services\CustomerAuthService;
use App\Modules\Customer\Contracts\WishlistContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class RegisterController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
        private readonly WishlistContract $wishlists,
    ) {}

    public function show(): View
    {
        return view('storefront.auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $guestWishlistIds = array_values(array_map('intval', (array) $request->session()->get('wishlist_product_ids', [])));

        $customer = $this->auth->register(
            name: (string) $data['name'],
            phone: (string) $data['phone'],
            email: isset($data['email']) ? (string) $data['email'] : null,
            password: (string) $data['password'],
            request: $request,
        );

        if ($guestWishlistIds !== []) {
            $this->wishlists->mergeGuestIntoCustomer($guestWishlistIds, $customer->id);
            $request->session()->forget('wishlist_product_ids');
        }

        return redirect()->route('account.index')->with('success', 'Đăng ký tài khoản thành công.');
    }
}

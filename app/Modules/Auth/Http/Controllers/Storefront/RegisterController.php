<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Auth\Services\CustomerAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class RegisterController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
    ) {}

    public function show(): View
    {
        return view('storefront.auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->auth->register(
            name: (string) $data['name'],
            phone: (string) $data['phone'],
            email: isset($data['email']) ? (string) $data['email'] : null,
            password: (string) $data['password'],
            request: $request,
        );

        return redirect()->route('account.index')->with('success', 'Đăng ký tài khoản thành công.');
    }
}

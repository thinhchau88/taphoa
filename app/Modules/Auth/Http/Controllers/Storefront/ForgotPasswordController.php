<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\ForgotPasswordRequest;
use App\Modules\Auth\Services\CustomerAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

final class ForgotPasswordController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
    ) {}

    public function show(): View
    {
        return view('storefront.auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $this->auth->sendResetLink((string) $request->validated('email'));

        // Same answer whether or not the address belongs to an account (no account enumeration).
        return back()->with('status', trans(Password::RESET_LINK_SENT));
    }
}

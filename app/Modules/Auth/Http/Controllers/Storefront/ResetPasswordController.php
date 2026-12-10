<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\ResetPasswordRequest;
use App\Modules\Auth\Services\CustomerAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

final class ResetPasswordController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
    ) {}

    public function show(Request $request, string $token): View
    {
        return view('storefront.auth.reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function store(ResetPasswordRequest $request): RedirectResponse
    {
        /** @var array{token: string, email: string, password: string, password_confirmation: string} $credentials */
        $credentials = $request->only('email', 'password', 'password_confirmation', 'token');
        $status = $this->auth->resetPassword($credentials);

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', trans($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => trans($status)]);
    }
}

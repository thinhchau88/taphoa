<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\AdminAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LoginController extends Controller
{
    public function __construct(
        private readonly AdminAuthService $auth,
    ) {}

    public function show(): View
    {
        return view('admin.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->auth->login(
            identifier: (string) $data['identifier'],
            password: (string) $data['password'],
            remember: $request->boolean('remember'),
            request: $request,
        );

        return redirect()->intended(route('admin.dashboard'))->with('success', 'Đăng nhập quản trị thành công.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->auth->logout($request);

        return redirect()->route('admin.login')->with('success', 'Đã đăng xuất khỏi trang quản trị.');
    }
}

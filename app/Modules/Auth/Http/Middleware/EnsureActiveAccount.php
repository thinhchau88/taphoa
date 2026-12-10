<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Shared\Contracts\AuthorizableAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures an authenticated user's account is still active on every request.
 * If an admin or customer was locked/disabled mid-session, they are logged out immediately.
 */
final class EnsureActiveAccount
{
    public function __construct(
        private readonly CustomerDirectory $customers,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin', 'admin/*', 'pos', 'pos/*')) {
            $admin = Auth::guard('admin')->user();

            if ($admin instanceof AuthorizableAdmin && ! $admin->isActiveAdmin()) {
                Auth::guard('admin')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('admin.login')
                    ->with('error', 'Tài khoản quản trị của bạn đã bị khóa.');
            }

            return $next($request);
        }

        $customerId = Auth::guard('customer')->id();
        if ($customerId !== null) {
            $customer = $this->customers->find((int) $customerId);
            if ($customer === null || $customer->status !== CustomerStatus::ACTIVE || $customer->isWalkIn) {
                Auth::guard('customer')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('error', 'Tài khoản của bạn đã bị khóa.');
            }
        }

        return $next($request);
    }
}

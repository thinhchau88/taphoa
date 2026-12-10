<?php

declare(strict_types=1);

namespace App\Modules\Role\Http\Middleware;

use App\Shared\Contracts\AuthorizableAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces a granular `module.action` permission on the `admin` guard.
 */
final class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin instanceof AuthorizableAdmin || ! $admin->isActiveAdmin()) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }

        if (! Gate::forUser($admin)->allows($permission)) {
            abort(403, 'Bạn không có quyền thực hiện thao tác này.');
        }

        return $next($request);
    }
}

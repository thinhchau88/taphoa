<?php

use App\Modules\Auth\Http\Middleware\EnsureActiveAccount;
use App\Modules\Role\Http\Middleware\EnsureAdminPermission;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every request gets an id that appears in logs and audit rows.
        $middleware->prepend(AssignRequestId::class);

        $middleware->web(append: [SecurityHeaders::class]);

        $middleware->alias([
            'permission' => EnsureAdminPermission::class,
            'active.account' => EnsureActiveAccount::class,
        ]);

        // Unauthenticated visitors to /admin or /pos go to the admin login page;
        // storefront visitors go to the customer login page.
        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin', 'admin/*', 'pos', 'pos/*')) {
                return route('admin.login');
            }

            return route('login');
        });

        // Authenticated users visiting guest-only auth pages go to their area home.
        $middleware->redirectUsersTo(function (Request $request): string {
            if ($request->is('admin', 'admin/*', 'pos', 'pos/*') && Auth::guard('admin')->check()) {
                return route('admin.dashboard');
            }

            if (Auth::guard('customer')->check()) {
                return route('account.index');
            }

            return route('home');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule violations are expected outcomes, not errors:
        // they are shown to the user and kept out of the error log.
        $exceptions->dontReport(BusinessException::class);

        $exceptions->render(function (BusinessException $e, Request $request) {
            if ($request->expectsJson()) {
                return ApiResponse::error($e->getMessage(), $e->errorCode(), $e->status(), $e->context() ?: null);
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        });
    })->create();

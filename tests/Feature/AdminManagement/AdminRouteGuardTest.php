<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * Structural RBAC check over every admin and POS route: a new management route cannot ship
 * without an authentication guard and a permission middleware.
 */
final class AdminRouteGuardTest extends AdminManagementTestCase
{
    /** Routes that are intentionally open to any signed-in admin or to guests. */
    private const OPEN = [
        'admin.login', 'admin.login.submit', 'admin.logout',
        'admin.password.request', 'admin.password.email', 'admin.password.reset', 'admin.password.update',
        'admin.dashboard', 'admin.profile', 'admin.profile.update', 'admin.profile.password',
        'admin.ui-kit',
        // Authorised per report inside ReportController (covered by Report\ReportTest).
        'admin.reports.index', 'admin.reports.show',
    ];

    /**
     * @return list<LaravelRoute>
     */
    private function managedRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ((str_starts_with($name, 'admin.') || str_starts_with($name, 'pos.')) && ! in_array($name, self::OPEN, true)
                && ! str_contains($name, 'password') && ! str_contains($name, 'login') && ! str_contains($name, 'ui-kit')) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    public function test_every_management_route_requires_admin_authentication_and_a_permission(): void
    {
        $routes = $this->managedRoutes();
        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $name = (string) $route->getName();

            $this->assertContains('auth:admin', $middleware, "{$name} must require the admin guard");
            $hasPermission = collect($middleware)->contains(
                fn ($m): bool => is_string($m) && (str_starts_with($m, 'permission:') || str_starts_with($m, 'can:')),
            );
            $this->assertTrue($hasPermission, "{$name} has no permission middleware");
        }
    }

    public function test_guests_are_redirected_from_every_parameterless_get_route(): void
    {
        foreach ($this->managedRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== []) {
                continue;
            }

            $this->get('/'.$route->uri())->assertRedirect();
        }
    }

    public function test_cashier_is_denied_every_management_area_but_pos(): void
    {
        $cashier = $this->cashier();
        $denied = [
            'admin.promotions.index', 'admin.sliders.index', 'admin.reports.index', 'admin.settings.index',
            'admin.admins.index', 'admin.roles.index', 'admin.price-lists.index', 'admin.credit.index',
            'admin.inventory.index', 'admin.suppliers.index', 'admin.purchase-orders.index',
            'admin.categories.index', 'admin.brands.index',
        ];

        foreach ($denied as $name) {
            $this->actingAs($cashier, 'admin')->get(route($name))->assertForbidden();
        }

        $this->actingAs($cashier, 'admin')->get(route('admin.orders.index'))->assertOk();
    }
}

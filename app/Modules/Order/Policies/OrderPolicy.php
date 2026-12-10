<?php

declare(strict_types=1);

namespace App\Modules\Order\Policies;

use App\Modules\Order\Models\Order;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Shared\Contracts\AuthorizableAdmin;

final class OrderPolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && ($this->checker->adminHasPermission($user->adminId(), 'order.view')
                || $this->checker->adminHasPermission($user->adminId(), 'orders.view'));
    }

    public function view(mixed $user, Order $order): bool
    {
        return $this->viewAny($user);
    }

    public function update(mixed $user, Order $order): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'orders.update');
    }
}

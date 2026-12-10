<?php

declare(strict_types=1);

namespace App\Modules\Payment\Policies;

use App\Modules\Payment\Models\Payment;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Shared\Contracts\AuthorizableAdmin;

final class PaymentPolicy
{
    public function __construct(
        private readonly PermissionChecker $checker,
    ) {}

    public function viewAny(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'payment.view');
    }

    public function view(mixed $user, Payment $payment): bool
    {
        return $this->viewAny($user);
    }

    public function record(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'payment.record');
    }

    public function refund(mixed $user): bool
    {
        return $user instanceof AuthorizableAdmin
            && $user->isActiveAdmin()
            && $this->checker->adminHasPermission($user->adminId(), 'payment.refund');
    }
}

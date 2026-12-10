<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * Narrow contract implemented by the Admin authenticatable model so the Role
 * module can evaluate super-admin authority without importing Admin internals.
 */
interface AuthorizableAdmin
{
    public function adminId(): int;

    public function adminName(): string;

    public function isSuperAdmin(): bool;

    public function isActiveAdmin(): bool;
}

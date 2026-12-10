<?php

declare(strict_types=1);

namespace App\Modules\Role\Events;

final readonly class RolePermissionsChanged
{
    public function __construct(
        public int $roleId,
        public string $roleCode,
    ) {}
}

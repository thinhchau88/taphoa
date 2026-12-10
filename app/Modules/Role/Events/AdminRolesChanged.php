<?php

declare(strict_types=1);

namespace App\Modules\Role\Events;

final readonly class AdminRolesChanged
{
    public function __construct(
        public int $adminId,
    ) {}
}

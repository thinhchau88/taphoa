<?php

declare(strict_types=1);

namespace App\Modules\Admin\Events;

use App\Modules\Admin\Enums\AdminStatus;

final readonly class AdminStatusChanged
{
    public function __construct(
        public int $adminId,
        public AdminStatus $status,
    ) {}
}

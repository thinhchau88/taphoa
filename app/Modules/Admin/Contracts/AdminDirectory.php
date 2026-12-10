<?php

declare(strict_types=1);

namespace App\Modules\Admin\Contracts;

use App\Modules\Admin\DTOs\AdminData;

interface AdminDirectory
{
    public function find(int $adminId): ?AdminData;

    public function findByIdentifier(string $identifier): ?AdminData;

    public function recordLogin(int $adminId, ?string $ipAddress): void;
}

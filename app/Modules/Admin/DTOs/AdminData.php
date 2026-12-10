<?php

declare(strict_types=1);

namespace App\Modules\Admin\DTOs;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Role\DTOs\RoleData;
use Carbon\CarbonInterface;

/**
 * @param  list<RoleData>  $roles
 */
final readonly class AdminData
{
    /**
     * @param  list<RoleData>  $roles
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public ?string $phone,
        public ?string $avatarPath,
        public bool $isSuperAdmin,
        public AdminStatus $status,
        public ?CarbonInterface $lastLoginAt,
        public ?string $lastLoginIp,
        public array $roles = [],
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Modules\Role\DTOs;

/**
 * @param  list<string>  $permissionCodes
 */
final readonly class RoleData
{
    /**
     * @param  list<string>  $permissionCodes
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $description,
        public bool $isSystem,
        public array $permissionCodes = [],
    ) {}
}

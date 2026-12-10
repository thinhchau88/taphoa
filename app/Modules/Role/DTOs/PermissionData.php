<?php

declare(strict_types=1);

namespace App\Modules\Role\DTOs;

final readonly class PermissionData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $module,
        public string $name,
        public ?string $description,
    ) {}
}

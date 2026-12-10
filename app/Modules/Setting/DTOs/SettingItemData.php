<?php

declare(strict_types=1);

namespace App\Modules\Setting\DTOs;

final readonly class SettingItemData
{
    public function __construct(
        public int $id,
        public string $group,
        public string $key,
        public ?string $value,
        public string $type,
        public ?string $description,
    ) {}
}

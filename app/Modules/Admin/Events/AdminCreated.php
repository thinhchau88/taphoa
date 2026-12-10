<?php

declare(strict_types=1);

namespace App\Modules\Admin\Events;

final readonly class AdminCreated
{
    public function __construct(
        public int $adminId,
        public string $email,
    ) {}
}

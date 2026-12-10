<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

interface WarehouseDirectory
{
    public function defaultWarehouseId(): int;
}

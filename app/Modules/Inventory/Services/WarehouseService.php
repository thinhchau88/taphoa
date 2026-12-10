<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Models\Warehouse;

final class WarehouseService implements WarehouseDirectory
{
    public function defaultWarehouseId(): int
    {
        $warehouse = Warehouse::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->first()
            ?? Warehouse::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        return $warehouse->id;
    }
}

<?php

namespace Database\Seeders;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        // The single warehouse of the store. Existing rows keep their edited name/address.
        Warehouse::query()->firstOrCreate(
            ['code' => Warehouse::DEFAULT_CODE],
            ['name' => 'Kho cửa hàng', 'is_default' => true, 'is_active' => true],
        );
    }
}

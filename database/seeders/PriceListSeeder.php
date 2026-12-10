<?php

namespace Database\Seeders;

use App\Modules\Pricing\Models\PriceList;
use Illuminate\Database\Seeder;

class PriceListSeeder extends Seeder
{
    public function run(): void
    {
        // The retail list is the base list: fallback for missing prices.
        PriceList::query()->firstOrCreate(
            ['code' => PriceList::CODE_RETAIL],
            ['name' => 'Bảng giá lẻ', 'description' => 'Bảng giá cơ sở, áp dụng cho khách lẻ.', 'is_base' => true, 'currency' => 'VND', 'is_active' => true],
        );

        PriceList::query()->firstOrCreate(
            ['code' => PriceList::CODE_WHOLESALE],
            ['name' => 'Bảng giá sỉ', 'description' => 'Áp dụng cho khách sỉ.', 'is_base' => false, 'currency' => 'VND', 'is_active' => true],
        );
    }
}

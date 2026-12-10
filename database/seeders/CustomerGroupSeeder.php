<?php

namespace Database\Seeders;

use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Pricing\Models\PriceList;
use Illuminate\Database\Seeder;

class CustomerGroupSeeder extends Seeder
{
    public function run(): void
    {
        $retailList = PriceList::query()->where('code', PriceList::CODE_RETAIL)->firstOrFail();
        $wholesaleList = PriceList::query()->where('code', PriceList::CODE_WHOLESALE)->firstOrFail();

        // New customers register into RETAIL; only an admin moves them to WHOLESALE.
        CustomerGroup::query()->firstOrCreate(
            ['code' => CustomerGroup::CODE_RETAIL],
            [
                'name' => 'Khách lẻ',
                'default_price_list_id' => $retailList->id,
                'is_registration_default' => true,
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        CustomerGroup::query()->firstOrCreate(
            ['code' => CustomerGroup::CODE_WHOLESALE],
            [
                'name' => 'Khách sỉ',
                'default_price_list_id' => $wholesaleList->id,
                'is_registration_default' => false,
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],
        );
    }
}

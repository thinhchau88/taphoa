<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Shared\Support\TextFolder;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->firstOrFail();

        Customer::query()->firstOrCreate(
            ['is_walk_in' => true],
            [
                'code' => 'WALKIN',
                'customer_group_id' => $retailGroup->id,
                'name' => 'Khách lẻ tại quầy',
                'search_name' => TextFolder::fold('Khách lẻ tại quầy'),
                'phone' => null,
                'email' => null,
                'password' => null,
                'credit_enabled' => false,
                'status' => CustomerStatus::ACTIVE,
            ],
        );
    }
}

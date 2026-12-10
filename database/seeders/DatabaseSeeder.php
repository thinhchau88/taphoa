<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds the reference data the application cannot run without.
 * Every seeder is idempotent: running it again changes nothing.
 * Order matters: customer groups point at price lists; admins/customers follow groups & roles.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            WarehouseSeeder::class,
            PriceListSeeder::class,
            CustomerGroupSeeder::class,
            SettingSeeder::class,
            RolePermissionSeeder::class,
            AdminSeeder::class,
            CustomerSeeder::class,
            UnitSeeder::class,
            PaymentMethodSeeder::class,
            StorefrontSeeder::class,
        ]);
    }
}

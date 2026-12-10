<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Product\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['code' => 'CAI', 'name' => 'Cái', 'symbol' => 'cái'],
            ['code' => 'CHAI', 'name' => 'Chai', 'symbol' => 'chai'],
            ['code' => 'LON', 'name' => 'Lon', 'symbol' => 'lon'],
            ['code' => 'GOI', 'name' => 'Gói', 'symbol' => 'gói'],
            ['code' => 'HOP', 'name' => 'Hộp', 'symbol' => 'hộp'],
            ['code' => 'LOC', 'name' => 'Lốc 6', 'symbol' => 'lốc'],
            ['code' => 'THUNG24', 'name' => 'Thùng 24', 'symbol' => 'thùng'],
            ['code' => 'KG', 'name' => 'Kilôgam', 'symbol' => 'kg'],
        ];

        foreach ($units as $unit) {
            Unit::query()->firstOrCreate(
                ['code' => $unit['code']],
                ['name' => $unit['name'], 'symbol' => $unit['symbol']],
            );
        }
    }
}

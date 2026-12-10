<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Support\BusinessTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $now = app(BusinessTime::class)->now();

        $methods = [
            [
                'code' => 'CASH',
                'name' => 'Tiền mặt',
                'is_active' => true,
                'supports_online' => false,
                'supports_pos' => true,
                'is_gateway' => false,
                'sort_order' => 1,
            ],
            [
                'code' => 'COD',
                'name' => 'Thanh toán khi nhận hàng (COD)',
                'is_active' => true,
                'supports_online' => true,
                'supports_pos' => false,
                'is_gateway' => false,
                'sort_order' => 2,
            ],
            [
                'code' => 'BANK_TRANSFER',
                'name' => 'Chuyển khoản ngân hàng',
                'is_active' => true,
                'supports_online' => true,
                'supports_pos' => true,
                'is_gateway' => false,
                'sort_order' => 3,
            ],
            [
                'code' => 'MOMO',
                'name' => 'Ví MoMo',
                'is_active' => true,
                'supports_online' => true,
                'supports_pos' => true,
                'is_gateway' => true,
                'sort_order' => 4,
            ],
            [
                'code' => 'ZALOPAY',
                'name' => 'ZaloPay',
                'is_active' => true,
                'supports_online' => true,
                'supports_pos' => true,
                'is_gateway' => true,
                'sort_order' => 5,
            ],
            [
                'code' => 'CREDIT',
                'name' => 'Ghi nợ (Công nợ)',
                'is_active' => true,
                'supports_online' => true,
                'supports_pos' => true,
                'is_gateway' => false,
                'sort_order' => 6,
            ],
        ];

        foreach ($methods as $method) {
            DB::table('payment_methods')->insertOrIgnore([
                'code' => $method['code'],
                'name' => $method['name'],
                'is_active' => $method['is_active'],
                'supports_online' => $method['supports_online'],
                'supports_pos' => $method['supports_pos'],
                'is_gateway' => $method['is_gateway'],
                'sort_order' => $method['sort_order'],
                'config' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}

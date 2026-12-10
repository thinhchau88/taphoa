<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Support\BusinessTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StorefrontSeeder extends Seeder
{
    public function run(): void
    {
        $now = app(BusinessTime::class)->now();

        if (! DB::table('sliders')->exists()) {
            DB::table('sliders')->insert([
                [
                    'title' => 'Tạp Hóa Tươi Ngon Mỗi Ngày',
                    'subtitle' => 'Hàng chính hãng, hạn sử dụng rõ ràng, giao nhanh tận nơi.',
                    'image_path' => null,
                    'link_url' => '/san-pham',
                    'button_text' => 'Mua sắm ngay',
                    'sort_order' => 1,
                    'is_active' => true,
                    'starts_at' => null,
                    'ends_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'title' => 'Ưu Đãi Mua Sỉ & Thùng Tiết Kiệm',
                    'subtitle' => 'Giá tốt theo bậc số lượng cho gia đình và cửa hàng.',
                    'image_path' => null,
                    'link_url' => '/san-pham?sort=featured',
                    'button_text' => 'Xem ưu đãi',
                    'sort_order' => 2,
                    'is_active' => true,
                    'starts_at' => null,
                    'ends_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        DB::table('promotions')->insertOrIgnore([
            [
                'code' => 'CHAO2026',
                'name' => 'Giảm 20.000₫ cho đơn từ 200.000₫',
                'description' => 'Áp dụng cho đơn hàng trực tuyến đạt giá trị tối thiểu 200.000₫.',
                'discount_type' => 'FIXED',
                'discount_value' => '20000.00',
                'min_order_amount' => '200000.00',
                'is_active' => true,
                'starts_at' => null,
                'ends_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }
}

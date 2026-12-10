<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Admin\Models\Admin;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Models\Attribute;
use App\Modules\Product\Models\AttributeValue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AttributeSeeder extends Seeder
{
    public function run(AttributeCatalog $attributes): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->first();
        $actorId = $admin?->id;
        $actorName = $admin->name ?? 'System';

        $defs = [
            ['name' => 'Hương vị', 'values' => ['Nguyên bản', 'Dâu', 'Socola', 'Cam', 'Chanh', 'Tôm chua cay', 'Bò hầm']],
            ['name' => 'Dung tích', 'values' => ['180ml', '330ml', '500ml', '1L', '1.5L']],
            ['name' => 'Khối lượng', 'values' => ['75g', '100g', '250g', '500g', '1kg']],
            ['name' => 'Đóng gói', 'values' => ['Gói lẻ', 'Lốc 4', 'Lốc 6', 'Hộp', 'Chai', 'Lon', 'Thùng 24']],
            ['name' => 'Màu sắc', 'values' => ['Trắng', 'Đỏ', 'Xanh lá', 'Vàng', 'Xanh dương']],
            ['name' => 'Xuất xứ', 'values' => ['Việt Nam', 'Thái Lan', 'Hàn Quốc', 'Nhật Bản', 'Indonesia']],
            ['name' => 'Loại bao bì', 'values' => ['Hộp giấy', 'Chai nhựa PET', 'Lon nhôm', 'Túi nilon', 'Chai thủy tinh']],
            ['name' => 'Độ ngọt', 'values' => ['Ít đường', 'Có đường', 'Không đường']],
            ['name' => 'Độ cay', 'values' => ['Không cay', 'Cay nhẹ', 'Cay nồng']],
            ['name' => 'Bảo quản', 'values' => ['Nhiệt độ thường', 'Ngăn mát tủ lạnh', 'Nơi khô ráo thoáng mát']],
            ['name' => 'Hạn sử dụng', 'values' => ['6 tháng', '9 tháng', '12 tháng', '24 tháng']],
            ['name' => 'Độ béo', 'values' => ['Tách béo', 'Ít béo', 'Nguyên kem']],
            ['name' => 'Mùi hương', 'values' => ['Chanh sả', 'Oải hương', 'Hoa anh đào', 'Bạc hà', 'Không mùi']],
            ['name' => 'Công dụng', 'values' => ['Giải khát', 'Bổ sung dinh dưỡng', 'Nêm nếm', 'Làm sạch']],
            ['name' => 'Đối tượng sử dụng', 'values' => ['Mọi lứa tuổi', 'Trẻ em', 'Người lớn', 'Gia đình']],
            ['name' => 'Thành phần chính', 'values' => ['Sữa bò tươi', 'Bột mì', 'Đậu nành', 'Trà xanh', 'Cà phê Robusta']],
            ['name' => 'Nồng độ', 'values' => ['Không cồn', 'Có ga', 'Nguyên chất']],
            ['name' => 'Kích cỡ', 'values' => ['Nhỏ', 'Vừa', 'Lớn', 'Siêu tiết kiệm']],
            ['name' => 'Độ giòn', 'values' => ['Giòn tan', 'Mềm xốp', 'Dai ngon']],
            ['name' => 'Tiêu chuẩn', 'values' => ['ISO 22000', 'HACCP', 'VietGAP']],
            ['name' => 'Quy cách lốc', 'values' => ['Lốc 4 hộp', 'Lốc 6 lon', 'Lốc 6 chai']],
            ['name' => 'Quy cách thùng', 'values' => ['Thùng 24', 'Thùng 30', 'Thùng 48']],
        ];

        $order = 1;
        foreach ($defs as $def) {
            $code = Str::slug($def['name'], '_');
            $attr = Attribute::query()->where('code', $code)->first();
            if ($attr === null) {
                $created = $attributes->createAttribute([
                    'name' => $def['name'],
                    'code' => $code,
                    'sort_order' => $order++,
                ], $actorId, $actorName);
                $attrId = $created->id;
            } else {
                $attrId = $attr->id;
                $order++;
            }

            foreach ($def['values'] as $vIdx => $val) {
                $valSlug = Str::slug($val);
                if (AttributeValue::query()->where('attribute_id', $attrId)->where('slug', $valSlug)->exists()) {
                    continue;
                }
                $attributes->addValue($attrId, $val, sortOrder: $vIdx + 1);
            }
        }
    }
}

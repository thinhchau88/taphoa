<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(CategoryCatalog $categories): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->first();
        $actorId = $admin?->id;
        $actorName = $admin->name ?? 'System';

        $tree = [
            [
                'name' => 'Đồ uống & Giải khát',
                'featured' => true,
                'desc' => 'Nước ngọt, trà đóng chai, nước suối và cà phê uống liền.',
                'children' => ['Nước ngọt có ga', 'Trà & Nước trái cây', 'Nước khoáng & Nước suối', 'Cà phê & Ca cao'],
            ],
            [
                'name' => 'Sữa & Chế phẩm sữa',
                'featured' => true,
                'desc' => 'Sữa tươi, sữa đặc, sữa chua uống và sữa hạt dinh dưỡng.',
                'children' => ['Sữa tươi tiệt trùng', 'Sữa chua & Men sống', 'Sữa đặc & Sữa bột', 'Sữa hạt dinh dưỡng'],
            ],
            [
                'name' => 'Mì, Miến, Cháo ăn liền',
                'featured' => true,
                'desc' => 'Thực phẩm ăn liền tiện lợi cho mọi bữa ăn.',
                'children' => ['Mì gói & Mì ly', 'Phở, Hủ tiếu, Miến', 'Cháo & Súp ăn liền'],
            ],
            [
                'name' => 'Bánh kẹo & Đồ ăn vặt',
                'featured' => true,
                'desc' => 'Snack, bánh quy, socola và các loại hạt ăn vặt.',
                'children' => ['Snack & Khoai tây chiên', 'Bánh quy & Bánh bông lan', 'Kẹo & Socola'],
            ],
            [
                'name' => 'Gia vị & Dầu ăn',
                'featured' => true,
                'desc' => 'Gia vị nêm nếm, nước mắm, nước tương và dầu ăn.',
                'children' => ['Dầu ăn thực vật', 'Nước mắm & Nước tương', 'Hạt nêm, Bột ngọt, Đường'],
            ],
            [
                'name' => 'Chăm sóc gia đình & Cá nhân',
                'featured' => true,
                'desc' => 'Nước giặt, nước rửa chén, dầu gội và giấy vệ sinh.',
                'children' => ['Giặt xả & Vệ sinh nhà cửa', 'Dầu gội & Sữa tắm', 'Khăn giấy & Giấy vệ sinh'],
            ],
        ];

        $sort = 1;
        foreach ($tree as $rootDef) {
            $rootSlug = Str::slug($rootDef['name']);
            $root = Category::query()->where('slug', $rootSlug)->first();
            if ($root === null) {
                $rootData = $categories->create([
                    'name' => $rootDef['name'],
                    'slug' => $rootSlug,
                    'description' => $rootDef['desc'],
                    'is_featured' => $rootDef['featured'],
                    'is_active' => true,
                    'sort_order' => $sort++,
                    'meta_title' => $rootDef['name'].' chính hãng',
                    'meta_description' => $rootDef['desc'],
                ], $actorId, $actorName);
                $rootId = $rootData->id;
            } else {
                $rootId = $root->id;
                $sort++;
            }

            foreach ($rootDef['children'] as $childName) {
                $childSlug = Str::slug($childName);
                if (Category::query()->where('slug', $childSlug)->exists()) {
                    $sort++;

                    continue;
                }

                $categories->create([
                    'parent_id' => $rootId,
                    'name' => $childName,
                    'slug' => $childSlug,
                    'description' => $childName.' chất lượng cao, giá tốt mỗi ngày.',
                    'is_featured' => false,
                    'is_active' => true,
                    'sort_order' => $sort++,
                    'meta_title' => $childName,
                    'meta_description' => $childName.' chính hãng tại cửa hàng.',
                ], $actorId, $actorName);
            }
        }
    }
}

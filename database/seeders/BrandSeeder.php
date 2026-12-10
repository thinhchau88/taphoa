<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Brand\Models\Brand;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BrandSeeder extends Seeder
{
    public function run(BrandCatalog $brands): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->first();
        $actorId = $admin?->id;
        $actorName = $admin->name ?? 'System';

        $names = [
            'Vinamilk', 'TH true MILK', 'Coca-Cola', 'PepsiCo', 'Suntory',
            'Hảo Hảo (Acecook)', 'Omachi', 'Masan Consumer', 'Chinsu', 'Nam Ngư',
            'Neptune', 'Simply', 'Tường An', 'Kinh Đô', 'Orion',
            'Oishi', 'Cosy', 'Nescafé', 'Trung Nguyên Legend', 'Milo',
            'Omo', 'Sunlight', 'Lifebuoy', 'P/S',
        ];

        $order = 1;
        foreach ($names as $name) {
            $slug = Str::slug($name);
            if (Brand::query()->where('slug', $slug)->exists()) {
                $order++;

                continue;
            }

            $brands->create([
                'name' => $name,
                'slug' => $slug,
                'description' => "Thương hiệu {$name} chính hãng.",
                'is_active' => true,
                'sort_order' => $order++,
            ], $actorId, $actorName);
        }
    }
}

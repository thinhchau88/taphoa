<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Models\Brand;
use App\Modules\Category\Models\Category;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Product;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductSeeder extends Seeder
{
    public function run(
        ProductCatalog $products,
        PriceListDirectory $priceLists,
        SupplierDirectory $suppliers,
        GoodsReceiptPort $receipts,
    ): void {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->first();
        $actorId = $admin->id ?? 1;
        $actorName = $admin->name ?? 'System';

        $retailList = PriceList::query()->where('code', 'RETAIL')->firstOrFail();
        $wholesaleList = PriceList::query()->where('code', 'WHOLESALE')->firstOrFail();

        $supplier = Supplier::query()->where('phone', '0909111222')->first();
        if ($supplier === null) {
            $supplierData = $suppliers->create([
                'name' => 'Nhà Phân Phối Hàng Tiêu Dùng Việt',
                'contact_name' => 'Anh Tuấn',
                'phone' => '0909111222',
                'email' => 'npp@taphoa.local',
                'address' => 'KCN Tân Bình, TP.HCM',
            ], $actorId, $actorName);
            $supplierId = $supplierData->id;
        } else {
            $supplierId = $supplier->id;
        }

        $items = [
            ['sku' => 'DEMO-COCA-330', 'name' => 'Nước ngọt Coca-Cola lon 330ml', 'cat' => 'Nước ngọt có ga', 'brand' => 'Coca-Cola', 'price' => 11000, 'wholesale' => 9500, 'cost' => 8000, 'featured' => true],
            ['sku' => 'DEMO-PEPSI-330', 'name' => 'Nước ngọt Pepsi lon 330ml', 'cat' => 'Nước ngọt có ga', 'brand' => 'PepsiCo', 'price' => 10500, 'wholesale' => 9000, 'cost' => 7500, 'featured' => true],
            ['sku' => 'DEMO-TEAPLUS-450', 'name' => 'Trà Ô Long TEA+ Plus 450ml', 'cat' => 'Trà & Nước trái cây', 'brand' => 'Suntory', 'price' => 12000, 'wholesale' => 10000, 'cost' => 8500, 'featured' => false],
            ['sku' => 'DEMO-AQUA-500', 'name' => 'Nước tinh khiết Aquafina 500ml', 'cat' => 'Nước khoáng & Nước suối', 'brand' => 'PepsiCo', 'price' => 6000, 'wholesale' => 4800, 'cost' => 3800, 'featured' => false],
            ['sku' => 'DEMO-NESCAFE-180', 'name' => 'Cà phê sữa đá Nescafé lon 180ml', 'cat' => 'Cà phê & Ca cao', 'brand' => 'Nescafé', 'price' => 14000, 'wholesale' => 12000, 'cost' => 9500, 'featured' => false],
            ['sku' => 'DEMO-TRUNGNGUYEN-G7', 'name' => 'Cà phê hòa tan G7 3in1 hộp 16 gói', 'cat' => 'Cà phê & Ca cao', 'brand' => 'Trung Nguyên Legend', 'price' => 54000, 'wholesale' => 48000, 'cost' => 40000, 'featured' => true],
            ['sku' => 'DEMO-VNM-1L', 'name' => 'Sữa tươi tiệt trùng Vinamilk 100% hộp 1L', 'cat' => 'Sữa tươi tiệt trùng', 'brand' => 'Vinamilk', 'price' => 38000, 'wholesale' => 34000, 'cost' => 29000, 'featured' => true],
            ['sku' => 'DEMO-THTRUE-1L', 'name' => 'Sữa tươi TH true MILK ít đường 1L', 'cat' => 'Sữa tươi tiệt trùng', 'brand' => 'TH true MILK', 'price' => 41000, 'wholesale' => 36500, 'cost' => 31000, 'featured' => true],
            ['sku' => 'DEMO-VNM-PROBI', 'name' => 'Sữa chua uống Probi lốc 5 chai 65ml', 'cat' => 'Sữa chua & Men sống', 'brand' => 'Vinamilk', 'price' => 26000, 'wholesale' => 23000, 'cost' => 19000, 'featured' => false],
            ['sku' => 'DEMO-ONGTHO-380', 'name' => 'Sữa đặc Ông Thọ trắng lon 380g', 'cat' => 'Sữa đặc & Sữa bột', 'brand' => 'Vinamilk', 'price' => 24000, 'wholesale' => 21500, 'cost' => 18000, 'featured' => false],
            ['sku' => 'DEMO-MILO-180', 'name' => 'Sữa lúa mạch Nestlé Milo lốc 4 hộp 180ml', 'cat' => 'Sữa hạt dinh dưỡng', 'brand' => 'Milo', 'price' => 32000, 'wholesale' => 28500, 'cost' => 24000, 'featured' => true],
            ['sku' => 'DEMO-TH-HAT', 'name' => 'Sữa hạt óc chó TH true NUT lốc 4 hộp', 'cat' => 'Sữa hạt dinh dưỡng', 'brand' => 'TH true MILK', 'price' => 48000, 'wholesale' => 43000, 'cost' => 36000, 'featured' => false],
            ['sku' => 'DEMO-HAOHAO-TOM', 'name' => 'Mì Hảo Hảo tôm chua cay gói 75g', 'cat' => 'Mì gói & Mì ly', 'brand' => 'Hảo Hảo (Acecook)', 'price' => 4500, 'wholesale' => 3900, 'cost' => 3200, 'featured' => true],
            ['sku' => 'DEMO-OMACHI-BO', 'name' => 'Mì khoai tây Omachi xốt bò hầm gói 80g', 'cat' => 'Mì gói & Mì ly', 'brand' => 'Omachi', 'price' => 9000, 'wholesale' => 7800, 'cost' => 6500, 'featured' => false],
            ['sku' => 'DEMO-PHO-BO', 'name' => 'Phở Đệ Nhất bò gói 65g', 'cat' => 'Phở, Hủ tiếu, Miến', 'brand' => 'Hảo Hảo (Acecook)', 'price' => 8500, 'wholesale' => 7200, 'cost' => 6000, 'featured' => false],
            ['sku' => 'DEMO-CHAO-GA', 'name' => 'Cháo tươi Sài Gòn vị gà gói 240g', 'cat' => 'Cháo & Súp ăn liền', 'brand' => 'Masan Consumer', 'price' => 19000, 'wholesale' => 16500, 'cost' => 13500, 'featured' => false],
            ['sku' => 'DEMO-OISHI-TOM', 'name' => 'Snack tôm cay Oishi gói 68g', 'cat' => 'Snack & Khoai tây chiên', 'brand' => 'Oishi', 'price' => 10000, 'wholesale' => 8500, 'cost' => 6800, 'featured' => false],
            ['sku' => 'DEMO-COSY-MARIE', 'name' => 'Bánh quy sữa Cosy Marie gói 144g', 'cat' => 'Bánh quy & Bánh bông lan', 'brand' => 'Cosy', 'price' => 22000, 'wholesale' => 19000, 'cost' => 15500, 'featured' => false],
            ['sku' => 'DEMO-ORION-CHOCO', 'name' => 'Bánh ChocoPie Orion hộp 12 cái 396g', 'cat' => 'Kẹo & Socola', 'brand' => 'Orion', 'price' => 58000, 'wholesale' => 52000, 'cost' => 44000, 'featured' => true],
            ['sku' => 'DEMO-SIMPLY-1L', 'name' => 'Dầu đậu nành Simply nguyên chất chai 1L', 'cat' => 'Dầu ăn thực vật', 'brand' => 'Simply', 'price' => 62000, 'wholesale' => 56000, 'cost' => 48000, 'featured' => false],
            ['sku' => 'DEMO-NEPTUNE-1L', 'name' => 'Dầu ăn thượng hạng Neptune Light 1L', 'cat' => 'Dầu ăn thực vật', 'brand' => 'Neptune', 'price' => 60000, 'wholesale' => 54000, 'cost' => 46000, 'featured' => false],
            ['sku' => 'DEMO-NAMNGU-750', 'name' => 'Nước mắm Nam Ngư 3in1 chai 750ml', 'cat' => 'Nước mắm & Nước tương', 'brand' => 'Nam Ngư', 'price' => 46000, 'wholesale' => 41000, 'cost' => 35000, 'featured' => false],
            ['sku' => 'DEMO-CHINSU-250', 'name' => 'Tương ớt Chinsu chai 250g', 'cat' => 'Hạt nêm, Bột ngọt, Đường', 'brand' => 'Chinsu', 'price' => 16000, 'wholesale' => 13500, 'cost' => 11000, 'featured' => false],
            ['sku' => 'DEMO-OMO-3KG', 'name' => 'Nước giặt OMO Matic cửa trên túi 3.6kg', 'cat' => 'Giặt xả & Vệ sinh nhà cửa', 'brand' => 'Omo', 'price' => 179000, 'wholesale' => 162000, 'cost' => 140000, 'featured' => false],
            ['sku' => 'DEMO-SUNLIGHT-750', 'name' => 'Nước rửa chén Sunlight Chanh chai 750g', 'cat' => 'Giặt xả & Vệ sinh nhà cửa', 'brand' => 'Sunlight', 'price' => 31000, 'wholesale' => 27000, 'cost' => 22000, 'featured' => false],
        ];

        $diskName = (string) config('filesystems.media_disk', 'public');
        $disk = Storage::disk($diskName);
        $receiptItems = [];

        foreach ($items as $idx => $item) {
            $slug = Str::slug($item['name']);
            if (Product::query()->where('slug', $slug)->exists()) {
                continue;
            }

            $category = Category::query()->where('slug', Str::slug($item['cat']))->first()
                ?? Category::query()->firstOrFail();
            $brand = Brand::query()->where('slug', Str::slug($item['brand']))->first();

            $product = $products->createProduct([
                'name' => $item['name'],
                'slug' => $slug,
                'category_id' => $category->id,
                'brand_id' => $brand?->id,
                'product_type' => 'SIMPLE',
                'sku' => $item['sku'],
                'barcode' => '893'.str_pad((string) (100000000 + $idx), 10, '0', STR_PAD_LEFT),
                'short_description' => "{$item['name']} chính hãng, giao nhanh tận nơi.",
                'description' => "{$item['name']} thuộc thương hiệu {$item['brand']}, sản phẩm thiết yếu chất lượng cao được kiểm soát hạn sử dụng theo quy chuẩn FEFO.",
                'status' => 'ACTIVE',
                'is_featured' => $item['featured'],
                'meta_title' => $item['name'],
                'meta_description' => "Mua {$item['name']} giá tốt chính hãng tại Tạp Hóa.",
            ], $actorId, $actorName);

            $unitId = $product->variants[0]->units[0]->id;

            // Sample image stored via Laravel Storage (public locally, S3-ready via MEDIA_DISK=s3).
            $imagePath = 'products/'.strtolower($item['sku']).'.jpg';
            if (! $disk->exists($imagePath)) {
                $bytes = $this->fetchOrGenerateImage($item['sku'], $item['name']);
                if ($bytes !== null) {
                    $disk->put($imagePath, $bytes);
                }
            }
            if ($disk->exists($imagePath)) {
                $products->addImage($product->id, $imagePath, $item['name'], true);
            }

            $priceLists->setPrice($retailList->id, $unitId, 1, $item['price'], reason: 'Seed giá bán lẻ', actorAdminId: $actorId, actorName: $actorName);
            $priceLists->setPrice($wholesaleList->id, $unitId, 1, $item['wholesale'], reason: 'Seed giá bán sỉ', actorAdminId: $actorId, actorName: $actorName);

            $receiptItems[] = [
                'variant_unit_id' => $unitId,
                'quantity' => 50,
                'unit_cost' => $item['cost'],
                'batch_code' => 'BATCH-'.$item['sku'],
                'expires_on' => now()->addMonths(8)->toDateString(),
            ];
        }

        if ($receiptItems !== []) {
            $receipts->createAndPostReceipt(
                items: $receiptItems,
                supplierId: $supplierId,
                note: 'Nhập kho hàng mẫu ban đầu (ProductSeeder)',
                actorAdminId: $actorId,
                actorName: $actorName,
            );
        }
    }

    private function fetchOrGenerateImage(string $sku, string $label): ?string
    {
        try {
            $response = Http::timeout(4)->get("https://picsum.photos/seed/{$sku}/600/600");
            if ($response->successful() && strlen($response->body()) > 512) {
                return $response->body();
            }
        } catch (Throwable) {
            // Fall through to local GD image fallback if offline.
        }

        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $img = imagecreatetruecolor(600, 600);
        if ($img === false) {
            return null;
        }

        $bg = imagecolorallocate($img, 242, 246, 246);
        $fg = imagecolorallocate($img, 6, 76, 80);
        if ($bg !== false) {
            imagefill($img, 0, 0, $bg);
        }
        if ($fg !== false) {
            imagestring($img, 5, 40, 290, Str::ascii($label), $fg);
        }

        ob_start();
        imagejpeg($img, null, 85);
        $data = ob_get_clean();
        imagedestroy($img);

        return is_string($data) && $data !== '' ? $data : null;
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Slider\Enums\BannerPosition;
use App\Modules\Slider\Models\Banner;
use App\Modules\Slider\Models\Slider;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo-only seeder for homepage slider images and promotional banners.
 * Kept strictly separate from production DatabaseSeeder.
 * Idempotent: never overwrites Admin-created or Admin-edited records.
 */
class BannerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $disk = Storage::disk((string) config('filesystems.media_disk', 'public'));
        $now = app(BusinessTime::class)->now();

        // 1. Ensure existing seeded slides without an image get a verified local image file on media_disk.
        $existingSliders = Slider::query()->orderBy('sort_order')->orderBy('id')->get();
        $slidePalette = [
            [6, 76, 80],   // Primary teal
            [21, 128, 61], // Fresh green
            [15, 102, 107],
        ];

        foreach ($existingSliders as $idx => $slider) {
            if ($slider->image_path !== null && $disk->exists($slider->image_path)) {
                continue;
            }
            $path = sprintf('sliders/demo-slide-%d.jpg', $idx + 1);
            if (! $disk->exists($path)) {
                $rgb = $slidePalette[$idx % count($slidePalette)];
                $bytes = $this->generateGraphic(1600, 500, $rgb, [189, 235, 105]);
                if ($bytes !== null) {
                    $disk->put($path, $bytes);
                }
            }
            if ($disk->exists($path)) {
                $slider->image_path = $path;
                $slider->save();
            }
        }

        // 2. Seed sample banners ONLY when the banners table is empty (preserves all Admin edits/deletions).
        if (Banner::query()->exists()) {
            return;
        }

        $demoBanners = [
            [
                'position' => BannerPosition::HOME_TILE->value,
                'title' => 'Đồ uống giải khát mỗi ngày',
                'subtitle' => 'Nước ngọt, trà đóng chai, sữa tươi chính hãng',
                'link_url' => '/san-pham',
                'button_text' => 'Mua ngay',
                'sort_order' => 1,
                'file' => 'banners/demo-tile-1.jpg',
                'bg' => [242, 246, 246],
                'fg' => [6, 76, 80],
                'w' => 600,
                'h' => 320,
            ],
            [
                'position' => BannerPosition::HOME_TILE->value,
                'title' => 'Ưu đãi mua thùng tiết kiệm',
                'subtitle' => 'Giá tốt theo bậc số lượng cho gia đình & cửa hàng',
                'link_url' => '/san-pham?sort=featured',
                'button_text' => 'Xem ưu đãi',
                'sort_order' => 2,
                'file' => 'banners/demo-tile-2.jpg',
                'bg' => [254, 243, 199],
                'fg' => [146, 64, 14],
                'w' => 600,
                'h' => 320,
            ],
            [
                'position' => BannerPosition::HOME_TILE->value,
                'title' => 'Nhu yếu phẩm thiết yếu',
                'subtitle' => 'Hạn sử dụng rõ ràng, kiểm soát FEFO',
                'link_url' => '/khuyen-mai',
                'button_text' => 'Khám phá',
                'sort_order' => 3,
                'file' => 'banners/demo-tile-3.jpg',
                'bg' => [240, 253, 244],
                'fg' => [21, 128, 61],
                'w' => 600,
                'h' => 320,
            ],
            [
                'position' => BannerPosition::HOME_WIDE->value,
                'title' => 'Tạp Hóa Chính Hãng — Giao Nhanh Trong Ngày',
                'subtitle' => 'Đặt hàng trực tuyến tiện lợi, thanh toán linh hoạt COD, chuyển khoản hoặc ví điện tử.',
                'link_url' => '/san-pham',
                'button_text' => 'Mua sắm ngay',
                'sort_order' => 1,
                'file' => 'banners/demo-wide-1.jpg',
                'bg' => [6, 76, 80],
                'fg' => [189, 235, 105],
                'w' => 1600,
                'h' => 300,
            ],
        ];

        foreach ($demoBanners as $b) {
            if (! $disk->exists($b['file'])) {
                $bytes = $this->generateGraphic($b['w'], $b['h'], $b['bg'], $b['fg']);
                if ($bytes !== null) {
                    $disk->put($b['file'], $bytes);
                }
            }

            Banner::query()->create([
                'position' => $b['position'],
                'title' => $b['title'],
                'subtitle' => $b['subtitle'],
                'image_path' => $disk->exists($b['file']) ? $b['file'] : null,
                'link_url' => $b['link_url'],
                'button_text' => $b['button_text'],
                'sort_order' => $b['sort_order'],
                'is_active' => true,
                'starts_at' => null,
                'ends_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $bgRgb
     * @param  array{0: int, 1: int, 2: int}  $accentRgb
     */
    private function generateGraphic(int $width, int $height, array $bgRgb, array $accentRgb): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $img = imagecreatetruecolor($width, $height);
        if ($img === false) {
            return null;
        }

        $bg = imagecolorallocate($img, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
        $accent = imagecolorallocate($img, $accentRgb[0], $accentRgb[1], $accentRgb[2]);
        if ($bg !== false) {
            imagefill($img, 0, 0, $bg);
        }
        if ($accent !== false) {
            imagefilledellipse($img, (int) ($width * 0.85), (int) ($height * 0.5), (int) ($height * 0.9), (int) ($height * 0.9), $accent);
        }

        ob_start();
        imagejpeg($img, null, 88);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Slider\Contracts;

use App\Modules\Slider\DTOs\BannerData;

interface BannerDirectory
{
    /**
     * Banners shown on the storefront now for a position: active and inside their display period.
     *
     * @return list<BannerData>
     */
    public function listActive(string $position): array;

    /**
     * @return list<BannerData>
     */
    public function listAll(): array;

    public function find(int $bannerId): ?BannerData;

    /**
     * @param  array<string, mixed>  $attributes  position, title, subtitle, image_path, link_url, button_text, sort_order, is_active, starts_at, ends_at
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BannerData;

    /**
     * @param  array<string, mixed>  $attributes  as create(); a missing image_path keeps the current image
     */
    public function update(int $bannerId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BannerData;

    public function delete(int $bannerId, ?int $actorAdminId = null, ?string $actorName = null): void;
}

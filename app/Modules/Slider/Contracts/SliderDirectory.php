<?php

declare(strict_types=1);

namespace App\Modules\Slider\Contracts;

use App\Modules\Slider\DTOs\SliderData;

interface SliderDirectory
{
    /**
     * Sliders shown on the storefront now: active and inside their display period.
     *
     * @return list<SliderData>
     */
    public function listActive(): array;

    /**
     * @return list<SliderData>
     */
    public function listAll(): array;

    public function find(int $sliderId): ?SliderData;

    /**
     * @param  array<string, mixed>  $attributes  title, subtitle, image_path, link_url, button_text, sort_order, is_active, starts_at, ends_at
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SliderData;

    /**
     * @param  array<string, mixed>  $attributes  as create(); a missing image_path keeps the current image
     */
    public function update(int $sliderId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SliderData;

    public function delete(int $sliderId, ?int $actorAdminId = null, ?string $actorName = null): void;
}

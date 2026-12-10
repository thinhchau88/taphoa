<?php

declare(strict_types=1);

namespace App\Modules\Slider\Services;

use App\Modules\Slider\Contracts\SliderDirectory;
use App\Modules\Slider\DTOs\SliderData;
use App\Modules\Slider\Models\Slider;
use App\Shared\Support\BusinessTime;

final class SliderService implements SliderDirectory
{
    public function __construct(
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<SliderData>
     */
    public function listActive(): array
    {
        $now = $this->time->now();

        return Slider::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Slider $s): SliderData => new SliderData(
                id: $s->id,
                title: $s->title,
                subtitle: $s->subtitle,
                imagePath: $s->image_path,
                linkUrl: $s->link_url,
                buttonText: $s->button_text,
                sortOrder: $s->sort_order,
            ))
            ->values()
            ->all();
    }
}

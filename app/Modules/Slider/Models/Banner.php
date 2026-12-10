<?php

declare(strict_types=1);

namespace App\Modules\Slider\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $position
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $image_path
 * @property string|null $link_url
 * @property string|null $button_text
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 */
class Banner extends Model
{
    protected $table = 'banners';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}

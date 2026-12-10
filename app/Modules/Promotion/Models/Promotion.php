<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $discount_type
 * @property string $discount_value
 * @property string $scope
 * @property string $min_order_amount
 * @property bool $is_stackable
 * @property bool $applies_to_all_groups
 * @property int|null $usage_limit_total
 * @property int|null $usage_limit_per_customer
 * @property int $used_count
 * @property bool $is_active
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 */
class Promotion extends Model
{
    protected $table = 'promotions';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_stackable' => 'boolean',
            'applies_to_all_groups' => 'boolean',
            'used_count' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}

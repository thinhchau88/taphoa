<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property bool $is_base
 * @property string $currency
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property bool $is_active
 */
class PriceList extends Model
{
    use SoftDeletes;

    public const CODE_RETAIL = 'RETAIL';

    public const CODE_WHOLESALE = 'WHOLESALE';

    protected $fillable = ['code', 'name', 'description', 'is_base', 'currency', 'starts_at', 'ends_at', 'is_active', 'created_by_admin_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_base' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property int $default_price_list_id
 * @property bool $is_registration_default
 * @property bool $is_system
 * @property bool $is_active
 * @property int $sort_order
 */
class CustomerGroup extends Model
{
    public const CODE_RETAIL = 'RETAIL';

    public const CODE_WHOLESALE = 'WHOLESALE';

    protected $fillable = [
        'code', 'name', 'description', 'default_price_list_id',
        'is_registration_default', 'is_system', 'is_active', 'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_registration_default' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

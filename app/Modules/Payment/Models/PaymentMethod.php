<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property bool $supports_online
 * @property bool $supports_pos
 * @property bool $is_gateway
 * @property int $sort_order
 * @property array<string, mixed>|null $config
 */
class PaymentMethod extends Model
{
    protected $table = 'payment_methods';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'supports_online' => 'boolean',
            'supports_pos' => 'boolean',
            'is_gateway' => 'boolean',
            'sort_order' => 'integer',
            'config' => 'array',
        ];
    }
}

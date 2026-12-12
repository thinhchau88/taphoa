<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $customer_id
 * @property int $product_id
 * @property CarbonImmutable $created_at
 */
class Wishlist extends Model
{
    protected $table = 'wishlists';

    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'product_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'product_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}

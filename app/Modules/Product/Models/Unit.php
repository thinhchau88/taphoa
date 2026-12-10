<?php

declare(strict_types=1);

namespace App\Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $symbol
 */
class Unit extends Model
{
    protected $fillable = [
        'code',
        'name',
        'symbol',
    ];
}

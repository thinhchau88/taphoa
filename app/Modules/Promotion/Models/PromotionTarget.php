<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $promotion_id
 * @property string $target_type
 * @property int $target_id
 */
class PromotionTarget extends Model
{
    public const TYPE_PRODUCT = 'PRODUCT';

    public const TYPE_CATEGORY = 'CATEGORY';

    protected $table = 'promotion_targets';

    public $timestamps = false;

    protected $guarded = ['id'];
}

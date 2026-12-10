<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit trail of customer group assignments and changes.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $from_group_id
 * @property int $to_group_id
 * @property int|null $customer_group_request_id
 * @property int|null $changed_by_admin_id
 * @property string|null $reason
 * @property CarbonInterface $created_at
 * @property-read CustomerGroup|null $fromGroup
 * @property-read CustomerGroup $toGroup
 */
class CustomerGroupHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'customer_id',
        'from_group_id',
        'to_group_id',
        'customer_group_request_id',
        'changed_by_admin_id',
        'reason',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function fromGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'from_group_id');
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function toGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'to_group_id');
    }
}

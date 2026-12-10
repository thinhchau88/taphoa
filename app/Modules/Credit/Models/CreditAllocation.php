<?php

declare(strict_types=1);

namespace App\Modules\Credit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $credit_transaction_id
 * @property int $customer_debt_id
 * @property string $amount
 * @property CarbonImmutable $created_at
 */
class CreditAllocation extends Model
{
    protected $table = 'credit_allocations';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<CreditTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(CreditTransaction::class, 'credit_transaction_id');
    }

    /**
     * @return BelongsTo<CustomerDebt, $this>
     */
    public function debt(): BelongsTo
    {
        return $this->belongsTo(CustomerDebt::class, 'customer_debt_id');
    }
}

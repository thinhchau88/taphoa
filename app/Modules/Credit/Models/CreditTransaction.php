<?php

declare(strict_types=1);

namespace App\Modules\Credit\Models;

use App\Modules\Credit\Enums\CreditTransactionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $credit_account_id
 * @property int $customer_id
 * @property int $sequence_no
 * @property CreditTransactionType $type
 * @property string $amount
 * @property string $balance_after
 * @property int|null $order_id
 * @property int|null $payment_id
 * @property int|null $reverses_transaction_id
 * @property string|null $reason
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
class CreditTransaction extends Model
{
    protected $table = 'credit_transactions';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence_no' => 'integer',
            'type' => CreditTransactionType::class,
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<CreditAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(CreditAllocation::class, 'credit_transaction_id');
    }
}

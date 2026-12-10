<?php

declare(strict_types=1);

namespace App\Modules\Credit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $balance
 * @property string $total_charged
 * @property string $total_paid
 * @property int $last_sequence_no
 * @property CarbonImmutable|null $last_transaction_at
 */
class CustomerCreditAccount extends Model
{
    protected $table = 'customer_credit_accounts';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_sequence_no' => 'integer',
            'last_transaction_at' => 'immutable_datetime',
        ];
    }
}

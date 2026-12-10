<?php

declare(strict_types=1);

namespace App\Modules\Credit\Models;

use App\Modules\Credit\Enums\CustomerDebtSourceType;
use App\Modules\Credit\Enums\CustomerDebtStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $credit_account_id
 * @property int $customer_id
 * @property int|null $order_id
 * @property CustomerDebtSourceType $source_type
 * @property string $original_amount
 * @property string $settled_amount
 * @property string $outstanding_amount
 * @property CustomerDebtStatus $status
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $settled_at
 * @property string|null $note
 */
class CustomerDebt extends Model
{
    protected $table = 'customer_debts';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_type' => CustomerDebtSourceType::class,
            'status' => CustomerDebtStatus::class,
            'opened_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }
}

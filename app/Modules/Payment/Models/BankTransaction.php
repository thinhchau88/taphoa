<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Enums\BankTransactionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $bank_reference
 * @property string $direction
 * @property string $amount
 * @property CarbonImmutable $transferred_at
 * @property string|null $content
 * @property string|null $sender_name
 * @property string $source
 * @property BankTransactionStatus $status
 * @property int|null $matched_order_id
 * @property string|null $matched_order_code
 * @property string|null $match_note
 * @property int|null $payment_id
 * @property string $excess_amount
 * @property string|null $reject_reason
 * @property array<string, mixed>|null $raw_row
 * @property int|null $created_by_admin_id
 * @property int|null $reviewed_by_admin_id
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $created_at
 */
class BankTransaction extends Model
{
    protected $table = 'bank_transactions';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BankTransactionStatus::class,
            'transferred_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'raw_row' => 'array',
        ];
    }
}

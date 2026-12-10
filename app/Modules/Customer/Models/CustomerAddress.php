<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $recipient_name
 * @property string $phone
 * @property string $address_line
 * @property string|null $ward
 * @property string|null $district
 * @property string|null $province
 * @property bool $is_default
 */
class CustomerAddress extends Model
{
    protected $table = 'customer_addresses';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }
}

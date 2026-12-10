<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use App\Modules\Customer\Enums\CustomerStatus;
use Carbon\CarbonInterface;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $code
 * @property int $customer_group_id
 * @property int|null $price_list_id
 * @property string $name
 * @property string $search_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $password
 * @property bool $is_walk_in
 * @property bool $credit_enabled
 * @property CustomerStatus $status
 * @property string|null $business_name
 * @property string|null $tax_code
 * @property string|null $note
 * @property CarbonInterface|null $email_verified_at
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $password_changed_at
 * @property string|null $remember_token
 * @property int|null $created_by_admin_id
 * @property-read CustomerGroup $group
 */
class Customer extends Model implements AuthenticatableContract, CanResetPasswordContract
{
    use Authenticatable;
    use CanResetPassword;
    use Notifiable;
    use SoftDeletes;

    protected $attributes = [
        'is_walk_in' => false,
        'credit_enabled' => false,
        'status' => 'ACTIVE',
        'remember_token' => null,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'code',
        'customer_group_id',
        'price_list_id',
        'name',
        'search_name',
        'phone',
        'email',
        'password',
        'is_walk_in',
        'credit_enabled',
        'status',
        'business_name',
        'tax_code',
        'note',
        'email_verified_at',
        'last_login_at',
        'password_changed_at',
        'created_by_admin_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_walk_in' => 'boolean',
            'credit_enabled' => 'boolean',
            'status' => CustomerStatus::class,
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    /**
     * @return HasMany<CustomerGroupHistory, $this>
     */
    public function groupHistories(): HasMany
    {
        return $this->hasMany(CustomerGroupHistory::class, 'customer_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function isActiveCustomer(): bool
    {
        return $this->status === CustomerStatus::ACTIVE && ! $this->trashed() && ! $this->is_walk_in;
    }
}

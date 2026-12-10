<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Enums\AdminStatus;
use App\Shared\Contracts\AuthorizableAdmin;
use Carbon\CarbonInterface;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $password
 * @property string|null $avatar_path
 * @property bool $is_super_admin
 * @property AdminStatus $status
 * @property CarbonInterface|null $last_login_at
 * @property string|null $last_login_ip
 * @property CarbonInterface|null $password_changed_at
 * @property string|null $remember_token
 */
class Admin extends Model implements AuthenticatableContract, AuthorizableAdmin, AuthorizableContract, CanResetPasswordContract
{
    use Authenticatable;
    use Authorizable;
    use CanResetPassword;
    use Notifiable;
    use SoftDeletes;

    protected $attributes = [
        'is_super_admin' => false,
        'status' => 'ACTIVE',
        'remember_token' => null,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'avatar_path',
        'is_super_admin',
        'status',
        'last_login_at',
        'last_login_ip',
        'password_changed_at',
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
            'is_super_admin' => 'boolean',
            'status' => AdminStatus::class,
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    public function adminId(): int
    {
        return $this->id;
    }

    public function adminName(): string
    {
        return $this->name;
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function isActiveAdmin(): bool
    {
        return $this->status === AdminStatus::ACTIVE && ! $this->trashed();
    }
}

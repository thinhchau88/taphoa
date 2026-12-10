<?php

declare(strict_types=1);

namespace App\Modules\Role\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property bool $is_system
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    public const CODE_SUPER_ADMIN = 'SUPER_ADMIN';

    public const CODE_MANAGER = 'MANAGER';

    public const CODE_CASHIER = 'CASHIER';

    public const CODE_WAREHOUSE = 'WAREHOUSE';

    public const CODE_ACCOUNTANT = 'ACCOUNTANT';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_system',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->withPivot('created_at');
    }
}

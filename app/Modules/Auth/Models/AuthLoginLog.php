<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use App\Modules\Auth\Enums\AuthGuard;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property AuthGuard $guard
 * @property int|null $user_id
 * @property string $identifier
 * @property bool $succeeded
 * @property string|null $failure_reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonInterface $created_at
 */
class AuthLoginLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'guard',
        'user_id',
        'identifier',
        'succeeded',
        'failure_reason',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guard' => AuthGuard::class,
            'succeeded' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}

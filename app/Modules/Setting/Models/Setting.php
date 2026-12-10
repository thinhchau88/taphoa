<?php

declare(strict_types=1);

namespace App\Modules\Setting\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property string $type
 * @property bool $is_encrypted
 * @property string|null $description
 */
class Setting extends Model
{
    public const TYPE_STRING = 'STRING';

    public const TYPE_INT = 'INT';

    public const TYPE_DECIMAL = 'DECIMAL';

    public const TYPE_BOOL = 'BOOL';

    public const TYPE_JSON = 'JSON';

    protected $fillable = ['group', 'key', 'value', 'type', 'is_encrypted', 'description', 'updated_by_admin_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }
}

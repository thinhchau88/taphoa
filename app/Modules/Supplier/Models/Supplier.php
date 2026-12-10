<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $search_name
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $tax_code
 * @property string|null $address
 * @property string|null $note
 * @property bool $is_active
 */
class Supplier extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'is_active' => true,
        'deleted_at' => null,
    ];

    protected $fillable = [
        'code',
        'name',
        'search_name',
        'contact_name',
        'phone',
        'email',
        'tax_code',
        'address',
        'note',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}

<?php

namespace App\Models;

use App\Enums\PropertyRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int $property_id
 * @property int $user_id
 * @property PropertyRole $role
 */
class PropertyMembership extends Pivot
{
    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = true;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PropertyRole::class,
        ];
    }
}

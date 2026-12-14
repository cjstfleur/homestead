<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['property_id', 'membership_id'])]
class TaskAssignment extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<PropertyMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(PropertyMembership::class);
    }
}

<?php

namespace App\Models;

use Database\Factories\ContractorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $property_id
 * @property string $business_name
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property string|null $trade
 * @property string|null $notes
 * @property int|null $rating
 * @property string|null $license_details
 * @property Carbon|null $license_verified_on
 * @property string|null $insurance_details
 * @property Carbon|null $insurance_verified_on
 * @property Carbon|null $archived_at
 */
#[Fillable([
    'business_name', 'contact_name', 'phone', 'email', 'website', 'trade',
    'notes', 'rating', 'license_details', 'license_verified_on', 'insurance_details', 'insurance_verified_on',
])]
class Contractor extends Model
{
    /** @use HasFactory<ContractorFactory> */
    use HasFactory;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<Quote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * License, insurance and other credential documents.
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Limit new associations to active contractors through the property relationship.
     *
     * @param  Builder<Contractor>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'license_verified_on' => 'date:Y-m-d',
            'insurance_verified_on' => 'date:Y-m-d',
            'archived_at' => 'datetime',
        ];
    }
}

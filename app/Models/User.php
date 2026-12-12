<?php

namespace App\Models;

use App\Enums\PropertyRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_property_id The preferred property. Only a navigation aid: verify membership before use.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PropertyMembership $membership Loaded through a membership relationship.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the properties the user is a member of.
     *
     * @return BelongsToMany<Property, $this, PropertyMembership, 'membership'>
     */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class)
            ->using(PropertyMembership::class)
            ->as('membership')
            ->withPivot('id', 'role')
            ->withTimestamps();
    }

    /**
     * Get the properties the user is a member of that are not archived.
     *
     * @return BelongsToMany<Property, $this, PropertyMembership, 'membership'>
     */
    public function activeProperties(): BelongsToMany
    {
        return $this->properties()->whereNull('properties.archived_at');
    }

    /**
     * Remember the property as the user's current property.
     *
     * The caller must have verified that the user may use the property.
     */
    public function selectProperty(Property $property): void
    {
        $this->forceFill(['current_property_id' => $property->id])->save();
    }

    /**
     * Get the properties, archived ones included, where the user is the only owner.
     *
     * @return BelongsToMany<Property, $this, PropertyMembership, 'membership'>
     */
    public function soleOwnedProperties(): BelongsToMany
    {
        return $this->properties()
            ->wherePivot('role', PropertyRole::Owner)
            ->whereDoesntHave('users', fn (Builder $owners) => $owners
                ->whereKeyNot($this->id)
                ->where('property_user.role', PropertyRole::Owner));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}

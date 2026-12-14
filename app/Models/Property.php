<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string $timezone
 * @property Currency $currency
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PropertyMembership $membership Loaded through a membership relationship.
 */
#[Fillable(['name', 'address', 'timezone', 'currency'])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    /**
     * Get the users who are members of the property.
     *
     * @return BelongsToMany<User, $this, PropertyMembership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(PropertyMembership::class)
            ->as('membership')
            ->withPivot('id', 'role')
            ->withTimestamps();
    }

    /**
     * Get the role the user has on the property, or null when the user is not a member.
     */
    public function roleOf(User $user): ?PropertyRole
    {
        return $this->users()->whereKey($user->id)->first()?->membership->role;
    }

    /**
     * Determine if the property has an owner other than the given user.
     *
     * Call it inside a transaction: it locks the owner memberships, so two
     * owners cannot remove or demote each other at the same time.
     */
    public function hasOwnerOtherThan(User $user): bool
    {
        return $this->users()
            ->wherePivot('role', PropertyRole::Owner)
            ->lockForUpdate()
            ->get(['users.id'])
            ->contains(fn (User $owner): bool => $owner->id !== $user->id);
    }

    /**
     * Archive the property and keep its records and memberships.
     */
    public function archive(): void
    {
        $this->forceFill(['archived_at' => now()])->save();
    }

    /**
     * Return an archived property to active use.
     */
    public function unarchive(): void
    {
        $this->forceFill(['archived_at' => null])->save();
    }

    /**
     * Determine if the property is archived.
     */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'archived_at' => 'datetime',
        ];
    }
}

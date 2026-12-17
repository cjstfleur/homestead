<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
     * Get rooms for this property, including rooms referenced by historical records.
     *
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * Check a room assignment inside the transaction that saves it.
     */
    public function canAssignRoom(?int $roomId, ?int $currentRoomId): bool
    {
        return $roomId === null || $roomId === $currentRoomId
            || $this->rooms()->active()->whereKey($roomId)->lockForUpdate()->first(['id']) !== null;
    }

    /** @return HasMany<Contractor, $this> */
    public function contractors(): HasMany
    {
        return $this->hasMany(Contractor::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<Quote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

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
     * Get the IDs of the property's owners and lock their memberships.
     *
     * Call it inside a transaction before a membership change, so concurrent
     * changes see the same owners and cannot leave the property without one.
     *
     * @return Collection<int, int>
     */
    public function lockOwnerIds(): Collection
    {
        return $this->users()
            ->wherePivot('role', PropertyRole::Owner)
            ->lockForUpdate()
            ->pluck('users.id');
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

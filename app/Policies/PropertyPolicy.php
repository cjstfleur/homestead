<?php

namespace App\Policies;

use App\Enums\PropertyRole;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PropertyPolicy
{
    /**
     * Determine whether the user can view the property.
     *
     * A nonmember gets a 404 response so the property's existence stays hidden.
     */
    public function view(User $user, Property $property): Response
    {
        return $property->roleOf($user) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can change the property settings, including archiving.
     */
    public function update(User $user, Property $property): Response
    {
        return match ($property->roleOf($user)) {
            PropertyRole::Owner => Response::allow(),
            PropertyRole::Member => Response::deny(__('Only owners can change property settings.')),
            null => Response::denyAsNotFound(),
        };
    }

    /**
     * Determine whether the user can grant, change and revoke memberships of the property.
     */
    public function manageMembers(User $user, Property $property): Response
    {
        return match ($property->roleOf($user)) {
            PropertyRole::Owner => Response::allow(),
            PropertyRole::Member => Response::deny(__('Only owners can manage members.')),
            null => Response::denyAsNotFound(),
        };
    }
}

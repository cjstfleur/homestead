<?php

namespace App\Http\Controllers;

use App\Enums\PropertyRole;
use App\Http\Requests\PropertyMemberRequest;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PropertyMemberController extends Controller
{
    /**
     * Show the members of the property, owners first.
     */
    public function index(Request $request, Property $property): Response
    {
        $members = $property->users()
            ->orderByRaw('property_user.role = ? desc', [PropertyRole::Owner->value])
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);

        $role = $members->firstWhere('id', $request->user()->id)?->membership->role;

        return Inertia::render('properties/Members', [
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'role' => $role?->value,
            ],
            'members' => $members->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->membership->role->value,
                'is_current_user' => $member->id === $request->user()->id,
            ]),
        ]);
    }

    /**
     * Grant an existing account access to the property.
     */
    public function store(PropertyMemberRequest $request, Property $property): RedirectResponse
    {
        $account = $request->account();

        try {
            $property->users()->attach($account, ['role' => $request->role()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'email' => __('This person is already a member of the property.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name can now access this property.', ['name' => $account->name])]);

        return to_route('properties.members.index', $property);
    }

    /**
     * Change the role of a member, keeping at least one owner.
     */
    public function update(Request $request, Property $property, User $user): RedirectResponse
    {
        $request->validate([
            'role' => ['required', 'string', Rule::enum(PropertyRole::class)],
        ]);

        $role = $request->enum('role', PropertyRole::class);

        DB::transaction(function () use ($property, $user, $role): void {
            if ($role === PropertyRole::Member && ! $property->hasOwnerOtherThan($user)) {
                throw ValidationException::withMessages([
                    'role' => __('A property needs at least one owner. Make another member an owner first.'),
                ]);
            }

            $property->users()->updateExistingPivot($user, ['role' => $role]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name is now :role.', [
            'name' => $user->name,
            'role' => $role === PropertyRole::Owner ? __('an owner') : __('a member'),
        ])]);

        return to_route('properties.members.index', $property);
    }

    /**
     * Revoke a member's access, keeping at least one owner.
     *
     * The revoked user loses access on their next request, because every
     * property route checks the membership again.
     */
    public function destroy(Request $request, Property $property, User $user): RedirectResponse
    {
        DB::transaction(function () use ($property, $user): void {
            if ($user->membership->role === PropertyRole::Owner && ! $property->hasOwnerOtherThan($user)) {
                throw ValidationException::withMessages([
                    'member' => __('A property needs at least one owner. Make another member an owner before you remove :name.', ['name' => $user->name]),
                ]);
            }

            $property->users()->detach($user);
        });

        if ($user->is($request->user())) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('You left :property.', ['property' => $property->name])]);

            return to_route('properties.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name no longer has access to this property.', ['name' => $user->name])]);

        return to_route('properties.members.index', $property);
    }
}

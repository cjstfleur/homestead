<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PropertyRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     *
     * The deletion is refused while the user is the only owner of a property,
     * archived properties included. Otherwise the user's memberships are removed
     * and the properties and their records are kept.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user): void {
            // Lock the owned properties so a co-owner cannot leave them at the same time.
            $user->properties()->wherePivot('role', PropertyRole::Owner)->lockForUpdate()->get();

            $soleOwnedPropertyNames = $user->soleOwnedProperties()->orderBy('name')->pluck('name');

            if ($soleOwnedPropertyNames->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'account' => __('You are the only owner of :properties. Add another owner before you delete your account.', [
                        'properties' => $soleOwnedPropertyNames->join(', ', ' and '),
                    ]),
                ]);
            }

            Auth::logout();

            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}

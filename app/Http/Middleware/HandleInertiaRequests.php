<?php

namespace App\Http\Middleware;

use App\Models\Property;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'workspace' => fn (): ?array => $request->user() ? $this->workspace($request->user()) : null,
        ];
    }

    /**
     * Get the active properties the user can switch between and the current one.
     *
     * The stored preference is only a navigation aid. A missing, archived or
     * revoked preference falls back to the first active property, so the
     * sidebar never shows a property the user can no longer use.
     *
     * @return array{currentProperty: array{id: int, name: string}|null, properties: list<array{id: int, name: string}>}
     */
    private function workspace(User $user): array
    {
        $properties = $user->activeProperties()
            ->orderBy('name')
            ->get(['properties.id', 'properties.name'])
            ->map(fn (Property $property): array => ['id' => $property->id, 'name' => $property->name]);

        return [
            'currentProperty' => $properties->firstWhere('id', $user->current_property_id) ?? $properties->first(),
            'properties' => array_values($properties->all()),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Http\Requests\PropertyRequest;
use App\Models\Property;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    /**
     * Show the properties the user is a member of.
     */
    public function index(Request $request): Response
    {
        $properties = $request->user()->properties()
            ->orderByRaw('archived_at is not null')
            ->orderBy('name')
            ->get();

        return Inertia::render('properties/Index', [
            'properties' => $properties->map(fn (Property $property): array => $this->present($property, $property->membership->role)),
            ...$this->formOptions(),
        ]);
    }

    /**
     * Create a property, make the creator its owner and switch the creator to it.
     */
    public function store(PropertyRequest $request): RedirectResponse
    {
        $property = DB::transaction(function () use ($request): Property {
            $property = Property::create($request->validated());

            $property->users()->attach($request->user(), ['role' => PropertyRole::Owner]);
            $request->user()->forceFill(['current_property_id' => $property->id])->save();

            return $property;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Property created.')]);

        return to_route('properties.show', $property);
    }

    /**
     * Show the property.
     */
    public function show(Request $request, Property $property): Response
    {
        return Inertia::render('properties/Show', [
            'property' => $this->present($property, $property->roleOf($request->user())),
            ...$this->formOptions(),
        ]);
    }

    /**
     * Update the property settings.
     */
    public function update(PropertyRequest $request, Property $property): RedirectResponse
    {
        $property->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Property updated.')]);

        return to_route('properties.show', $property);
    }

    /**
     * Archive the property and keep its records.
     */
    public function archive(Property $property): RedirectResponse
    {
        $property->archive();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Property archived.')]);

        return to_route('properties.show', $property);
    }

    /**
     * Restore an archived property.
     */
    public function restore(Property $property): RedirectResponse
    {
        $property->unarchive();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Property restored.')]);

        return to_route('properties.show', $property);
    }

    /**
     * Make the property the user's current property and remember the choice.
     *
     * An archived property is refused with a toast, because the switcher
     * only offers it from a page that was open before the property was archived.
     */
    public function select(Request $request, Property $property): RedirectResponse
    {
        if ($property->isArchived()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Restore this property before you select it.')]);

            return back();
        }

        $request->user()->forceFill(['current_property_id' => $property->id])->save();

        return to_route('properties.show', $property);
    }

    /**
     * Get the property attributes the pages display.
     *
     * @return array{id: int, name: string, address: string|null, timezone: string, currency: string, archived_at: string|null, role: string|null}
     */
    private function present(Property $property, ?PropertyRole $role): array
    {
        return [
            'id' => $property->id,
            'name' => $property->name,
            'address' => $property->address,
            'timezone' => $property->timezone,
            'currency' => $property->currency->value,
            'archived_at' => $property->archived_at?->toIso8601String(),
            'role' => $role?->value,
        ];
    }

    /**
     * Get the choices the property form offers.
     *
     * @return array{timezones: list<string>, currencies: list<array{value: string, label: string}>}
     */
    private function formOptions(): array
    {
        return [
            'timezones' => DateTimeZone::listIdentifiers(),
            'currencies' => array_values(array_map(fn (Currency $currency): array => [
                'value' => $currency->value,
                'label' => $currency->label(),
            ], Currency::cases())),
        ];
    }
}

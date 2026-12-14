<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Units\CreateUnit;
use App\Actions\Units\ReturnUnitToService;
use App\Actions\Units\TakeUnitOutOfService;
use App\Actions\Units\UpdateUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitRequest;
use App\Models\Station;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Units: add trucks, edit them, and take them out of service (A3).
 *
 * Only administrators can reach these screens (App\Policies\UnitPolicy).
 * The rules live in App\Actions\Units; this class connects them to the screens.
 *
 * There's no delete. A unit with past checks and mileage has to stay in the
 * records, so a retired unit is taken out of service instead.
 */
class UnitController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Unit::class);

        return view('admin.units.index', [
            'units' => Unit::with('station')
                ->orderByRaw('out_of_service_at is not null')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Unit::class);

        return view('admin.units.form', ['unit' => new Unit, 'stations' => $this->stations()]);
    }

    public function store(UnitRequest $request, CreateUnit $createUnit): RedirectResponse
    {
        Gate::authorize('create', Unit::class);

        $unit = $createUnit->handle($request->validated());

        return redirect()->route('admin.units.index')->with('status', "Added {$unit->name}.");
    }

    public function edit(Unit $unit): View
    {
        Gate::authorize('update', $unit);

        return view('admin.units.form', ['unit' => $unit, 'stations' => $this->stations()]);
    }

    public function update(UnitRequest $request, Unit $unit, UpdateUnit $updateUnit): RedirectResponse
    {
        Gate::authorize('update', $unit);

        $updateUnit->handle($unit, $request->validated());

        return redirect()->route('admin.units.index')->with('status', "Saved changes to {$unit->name}.");
    }

    public function outOfService(Unit $unit, TakeUnitOutOfService $takeOutOfService): RedirectResponse
    {
        Gate::authorize('update', $unit);

        $takeOutOfService->handle($unit);

        return back()->with('status', "{$unit->name} is out of service. It won't appear on new truck checks or schedules.");
    }

    public function returnToService(Unit $unit, ReturnUnitToService $returnToService): RedirectResponse
    {
        Gate::authorize('update', $unit);

        $returnToService->handle($unit);

        return back()->with('status', "{$unit->name} is back in service.");
    }

    /** @return Collection<int, Station> */
    private function stations(): Collection
    {
        return Station::orderBy('name')->get();
    }
}

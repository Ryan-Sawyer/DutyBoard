<?php

namespace App\Http\Controllers;

use App\Actions\Mileage\EnterRunMileage;
use App\Http\Requests\MileageEntryRequest;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Run mileage: crews enter start and end odometer readings for each run
 * (A7), and supervisors look back through them by unit and date.
 *
 * Who can do what is in App\Policies\MileageEntryPolicy. The rules live in
 * App\Actions\Mileage; this class connects them to the screens.
 *
 * There's no edit or delete. Supervisor corrections (A8) come next.
 */
class MileageController extends Controller
{
    /** Which entries the list shows. */
    private const SHOWING = [
        'all' => 'All entries',
        'warnings' => 'With warnings',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', MileageEntry::class);

        $filters = $request->validate([
            'show' => ['nullable', 'in:'.implode(',', array_keys(self::SHOWING))],
            'unit' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $showing = $filters['show'] ?? 'all';

        $entries = MileageEntry::with(['unit', 'user'])
            ->when($showing === 'warnings', fn ($query) => $query->withWarnings())
            ->when($filters['unit'] ?? null, fn ($query, $unit) => $query->where('unit_id', $unit))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('run_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('run_date', '<=', $to))
            ->orderByDesc('run_date')
            ->orderByDesc('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('mileage.index', [
            'entries' => $entries,
            'showing' => $showing,
            'options' => self::SHOWING,
            'filters' => $filters,
            // Out-of-service units are listed too, so their history can be looked up.
            'units' => Unit::orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', MileageEntry::class);

        $units = Unit::inService()->with('latestMileageEntry')->orderBy('name')->get();

        return view('mileage.create', [
            'units' => $units,
            'people' => User::active()->orderBy('name')->get(),
            'selectedUnit' => $request->integer('unit') ?: null,
            'maxOdometer' => MileageEntryRequest::MAX_ODOMETER,
        ]);
    }

    public function store(MileageEntryRequest $request, EnterRunMileage $enterRunMileage): RedirectResponse
    {
        $entry = $enterRunMileage->handle(
            $request->user(),
            Unit::findOrFail($request->validated('unit_id')),
            $request->safe()->only(['run_date', 'run_number', 'start_odometer', 'end_odometer']),
            array_map('intval', $request->validated('crew')),
            $request->boolean('confirm_readings'),
        );

        $miles = $entry->miles();
        $message = "Mileage saved. {$entry->unit->name}, run {$entry->run_number}: ".number_format($miles).($miles === 1 ? ' mile.' : ' miles.');

        if ($entry->hasWarnings()) {
            $message .= ' A supervisor can see the warning and correct the entry if needed.';
        }

        return redirect()->route('mileage.show', $entry)->with('status', $message);
    }

    public function show(MileageEntry $mileageEntry): View
    {
        Gate::authorize('view', $mileageEntry);

        $mileageEntry->load(['unit', 'user', 'crew']);

        return view('mileage.show', ['entry' => $mileageEntry]);
    }
}

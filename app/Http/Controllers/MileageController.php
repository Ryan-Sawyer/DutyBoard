<?php

namespace App\Http\Controllers;

use App\Actions\Mileage\CorrectRunMileage;
use App\Actions\Mileage\EnterRunMileage;
use App\Actions\Mileage\RemoveDuplicateRun;
use App\Http\Requests\DuplicateRemovalRequest;
use App\Http\Requests\MileageCorrectionRequest;
use App\Http\Requests\MileageEntryRequest;
use App\Models\MileageCorrection;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Run mileage: crews enter start and end odometer readings for each run
 * (A7), and supervisors look back through them by unit and date and correct
 * them with a reason (A8).
 *
 * Who can do what is in App\Policies\MileageEntryPolicy. The rules live in
 * App\Actions\Mileage; this class connects them to the screens.
 *
 * There's no edit or delete. A correction is the only way to change an
 * entry, and it keeps the values before and after (decision 0011). A run
 * logged twice is removed by an administrator, which clears its values but
 * keeps the row and who removed it (decision 0012).
 */
class MileageController extends Controller
{
    /** Which entries the list shows. */
    private const SHOWING = [
        'all' => 'All entries',
        'warnings' => 'With warnings',
        'corrected' => 'Corrected',
        'removed' => 'Removed duplicates',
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

        $entries = MileageEntry::with(['unit', 'user', 'removedBy'])
            ->withCount('corrections')
            ->when($showing === 'removed', fn ($query) => $query->removed(), fn ($query) => $query->notRemoved())
            ->when($showing === 'warnings', fn ($query) => $query->withWarnings())
            ->when($showing === 'corrected', fn ($query) => $query->corrected())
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

        $mileageEntry->load(['unit', 'user', 'crew', 'corrections.user', 'removedBy']);

        // Corrections store units and crew by id. Look up their names,
        // including units and people that have since been changed.
        $unitIds = [];
        $userIds = [];
        foreach ($mileageEntry->corrections as $correction) {
            foreach (['from', 'to'] as $side) {
                if (isset($correction->field_changes['unit_id'])) {
                    $unitIds[] = $correction->field_changes['unit_id'][$side];
                }
                if (isset($correction->field_changes['crew'])) {
                    array_push($userIds, ...$correction->field_changes['crew'][$side]);
                }
            }
        }

        return view('mileage.show', [
            'entry' => $mileageEntry,
            'unitNames' => Unit::whereKey(array_unique($unitIds))->pluck('name', 'id'),
            'personNames' => User::whereKey(array_unique($userIds))->pluck('name', 'id'),
            'fieldLabels' => MileageCorrection::FIELDS,
        ]);
    }

    /** The correction form, filled in with the entry's current values (A8). */
    public function editCorrection(MileageEntry $mileageEntry): View
    {
        Gate::authorize('correct', $mileageEntry);

        $mileageEntry->load(['unit', 'crew'])->loadCount('corrections');
        $crewIds = $mileageEntry->crew->pluck('id')->all();

        return view('mileage.correct', [
            'entry' => $mileageEntry,
            // Every unit, so a past run can be moved to one that's out of service now.
            'units' => Unit::orderBy('name')->get(),
            // Active people, plus anyone on the crew whose account has since been deactivated.
            'people' => User::where(fn ($query) => $query->whereNull('deactivated_at')->orWhereIn('id', $crewIds))
                ->orderBy('name')->get(),
            'crewIds' => $crewIds,
            'maxOdometer' => MileageEntryRequest::MAX_ODOMETER,
        ]);
    }

    public function correct(MileageCorrectionRequest $request, MileageEntry $mileageEntry, CorrectRunMileage $correctRunMileage): RedirectResponse
    {
        $entry = $correctRunMileage->handle(
            $request->user(),
            $mileageEntry,
            $request->safe()->only(['unit_id', 'run_date', 'run_number', 'start_odometer', 'end_odometer']),
            array_map('intval', $request->validated('crew')),
            $request->validated('reason'),
            (int) $request->validated('seen_corrections'),
            $request->boolean('confirm_readings'),
        );

        $miles = $entry->miles();

        return redirect()->route('mileage.show', $entry)->with(
            'status',
            "Correction saved. {$entry->unit->name}, run {$entry->run_number}: ".number_format($miles).($miles === 1 ? ' mile.' : ' miles.')
        );
    }

    /** The form to remove a run that was logged twice (decision 0012). */
    public function editRemoval(MileageEntry $mileageEntry): View
    {
        Gate::authorize('removeDuplicate', $mileageEntry);

        $mileageEntry->load(['unit', 'user', 'crew']);

        return view('mileage.remove', ['entry' => $mileageEntry]);
    }

    public function remove(DuplicateRemovalRequest $request, MileageEntry $mileageEntry, RemoveDuplicateRun $removeDuplicateRun): RedirectResponse
    {
        $runNumber = $mileageEntry->run_number;

        $entry = $removeDuplicateRun->handle($request->user(), $mileageEntry, $request->validated('reason'));

        return redirect()->route('mileage.show', $entry)->with(
            'status',
            "Duplicate removed. {$entry->unit->name}, run {$runNumber} no longer counts in mileage. Its row stays, with who removed it."
        );
    }
}

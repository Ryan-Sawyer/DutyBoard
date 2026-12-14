<?php

namespace App\Http\Controllers;

use App\Actions\TruckChecks\ReviewTruckCheck;
use App\Actions\TruckChecks\SubmitTruckCheck;
use App\Http\Requests\TruckCheckRequest;
use App\Http\Requests\TruckCheckReviewRequest;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateVersion;
use App\Models\TruckCheck;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Truck checks: crews complete them from a phone (A5), and supervisors see
 * the list, review deficiencies, and look back through history (A6).
 *
 * Who can do what is in App\Policies\TruckCheckPolicy. The rules live in
 * App\Actions\TruckChecks; this class connects them to the screens.
 *
 * There's no edit or delete. A submitted check is locked.
 */
class TruckCheckController extends Controller
{
    /** Which checks the list shows. Supervisors land on the ones waiting for review. */
    private const STATUSES = [
        'open' => 'Open deficiencies',
        'deficiencies' => 'All with deficiencies',
        'all' => 'All checks',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', TruckCheck::class);

        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(self::STATUSES))],
            'unit' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $status = $filters['status'] ?? 'open';

        $checks = TruckCheck::with(['unit', 'user', 'reviewer'])
            ->when($status === 'open', fn ($query) => $query->needingReview())
            ->when($status === 'deficiencies', fn ($query) => $query->withDeficiencies())
            ->when($filters['unit'] ?? null, fn ($query, $unit) => $query->where('unit_id', $unit))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('submitted_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('submitted_at', '<=', $to))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('truck-checks.index', [
            'checks' => $checks,
            'statuses' => self::STATUSES,
            'status' => $status,
            'filters' => $filters,
            // Out-of-service units are listed too, so their history can be looked up.
            'units' => Unit::orderBy('name')->get(),
            'openCount' => TruckCheck::needingReview()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', TruckCheck::class);

        return view('truck-checks.create', [
            'version' => ChecklistTemplate::current()?->latestVersion,
            'units' => Unit::inService()->orderBy('name')->get(),
            'selectedUnit' => $request->integer('unit') ?: null,
        ]);
    }

    public function store(TruckCheckRequest $request, SubmitTruckCheck $submitTruckCheck): RedirectResponse
    {
        $check = $submitTruckCheck->handle(
            $request->user(),
            Unit::findOrFail($request->validated('unit_id')),
            ChecklistTemplateVersion::findOrFail($request->validated('checklist_template_version_id')),
            $request->validated('answers', []),
        );

        $message = match ($check->deficiency_count) {
            0 => 'Check submitted. No deficiencies.',
            1 => 'Check submitted. 1 deficiency was sent to a supervisor for review.',
            default => "Check submitted. {$check->deficiency_count} deficiencies were sent to a supervisor for review.",
        };

        return redirect()->route('truck-checks.show', $check)->with('status', $message);
    }

    public function show(TruckCheck $truckCheck): View
    {
        Gate::authorize('view', $truckCheck);

        $truckCheck->load(['unit', 'user', 'reviewer', 'checklistVersion', 'answers']);

        return view('truck-checks.show', [
            'check' => $truckCheck,
            'sections' => $truckCheck->answers->groupBy('section'),
        ]);
    }

    public function review(TruckCheckReviewRequest $request, TruckCheck $truckCheck, ReviewTruckCheck $reviewTruckCheck): RedirectResponse
    {
        $reviewTruckCheck->handle($request->user(), $truckCheck, $request->validated('review_note'));

        return redirect()->route('truck-checks.show', $truckCheck)
            ->with('status', "Marked the {$truckCheck->unit->name} check reviewed.");
    }
}

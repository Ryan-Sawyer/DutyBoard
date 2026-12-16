<?php

namespace App\Http\Controllers;

use App\Models\MileageEntry;
use App\Models\Unit;
use App\Reports\MileageReport;
use App\Reports\MileageReportRow;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports for supervisors and administrators, with CSV downloads (A11).
 *
 * The mileage report shows miles by unit for a date range, with totals. The
 * rules for what counts are in App\Reports\MileageReport.
 */
class ReportController extends Controller
{
    /** The CSV downloads the mileage report offers. */
    private const MILEAGE_DOWNLOADS = ['units', 'runs'];

    public function mileage(Request $request): View
    {
        Gate::authorize('report', MileageEntry::class);

        $report = $this->mileageReport($request);
        $rows = $report->byUnit();

        return view('reports.mileage', [
            'report' => $report,
            'rows' => $rows,
            'total' => MileageReport::total($rows),
            'endBelowStart' => $report->runsWithEndBelowStart(),
            // Out-of-service units are listed too, so their history can be reported on.
            'units' => Unit::orderBy('name')->get(),
        ]);
    }

    public function mileageCsv(Request $request): StreamedResponse
    {
        Gate::authorize('report', MileageEntry::class);

        $request->validate(['rows' => ['required', 'in:'.implode(',', self::MILEAGE_DOWNLOADS)]]);
        $report = $this->mileageReport($request);

        if ($request->query('rows') === 'runs') {
            return Csv::download(
                "dutyboard-mileage-runs-{$report->fileSlug()}.csv",
                ['Date', 'Unit', 'Run number', 'Start odometer', 'End odometer', 'Miles', 'Crew', 'Entered by', 'Corrected', 'Warnings'],
                $report->runs()->map(fn (MileageEntry $entry) => [
                    $entry->run_date->toDateString(),
                    $entry->unit->name,
                    $entry->run_number,
                    $entry->start_odometer,
                    $entry->end_odometer,
                    $entry->miles(),
                    $entry->crew->pluck('name')->join('; '),
                    $entry->user->name,
                    $entry->isCorrected() ? 'Yes' : 'No',
                    collect($entry->warningList())->map->label()->join('; '),
                ]),
            );
        }

        $rows = $report->byUnit();
        $line = fn (MileageReportRow $row) => [
            $row->unit?->name ?? 'Total',
            $row->runs,
            $row->miles,
            $row->corrected,
            $row->withWarnings,
            $row->endBelowStart,
        ];

        return Csv::download(
            "dutyboard-mileage-by-unit-{$report->fileSlug()}.csv",
            ['Unit', 'Runs', 'Miles', 'Corrected runs', 'Runs with warnings', 'Runs with end below start'],
            [...$rows->map($line), $line(MileageReport::total($rows))],
        );
    }

    /**
     * The date range and unit from the form. With no dates, the report covers
     * this month so far.
     */
    private function mileageReport(Request $request): MileageReport
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
            'unit' => ['nullable', 'integer', 'exists:units,id'],
        ], [
            'to.after_or_equal' => 'The To date must be on or after the From date.',
        ]);

        $today = CarbonImmutable::today();
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from']) : $today->startOfMonth();
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to']) : $today;

        // A From date after today with no To date would make an empty, backwards range.
        if ($to->lt($from)) {
            $to = $from;
        }

        return new MileageReport($from, $to, isset($filters['unit']) ? Unit::find($filters['unit']) : null);
    }
}

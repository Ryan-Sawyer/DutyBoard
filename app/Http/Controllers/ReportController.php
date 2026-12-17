<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MileageEntry;
use App\Models\TruckCheck;
use App\Models\TruckCheckAnswer;
use App\Models\Unit;
use App\Reports\MileageReport;
use App\Reports\MileageReportRow;
use App\Reports\TruckCheckReport;
use App\Reports\TruckCheckReportRow;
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
 * truck check report shows checks by unit and day, with deficiencies. The
 * rules for what counts are in App\Reports.
 *
 * Every CSV download is written to the audit log, because the files take
 * staff names off the server. Opening a report page isn't logged.
 */
class ReportController extends Controller
{
    /** The CSV downloads the mileage report offers. */
    private const MILEAGE_DOWNLOADS = ['units', 'runs'];

    /** The CSV downloads the truck check report offers. */
    private const TRUCK_CHECK_DOWNLOADS = ['units', 'checks', 'deficiencies'];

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
        $this->logDownload('mileage', $request->query('rows'), $report);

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

    public function truckChecks(Request $request): View
    {
        Gate::authorize('report', TruckCheck::class);

        $report = $this->truckCheckReport($request);
        $rows = $report->byUnit();

        return view('reports.truck-checks', [
            'report' => $report,
            'rows' => $rows,
            'total' => TruckCheckReport::total($rows),
            'openDeficiencies' => $report->openDeficiencies(),
            // Out-of-service units are listed too, so their history can be reported on.
            'units' => Unit::orderBy('name')->get(),
        ]);
    }

    public function truckChecksCsv(Request $request): StreamedResponse
    {
        Gate::authorize('report', TruckCheck::class);

        $request->validate(['rows' => ['required', 'in:'.implode(',', self::TRUCK_CHECK_DOWNLOADS)]]);
        $report = $this->truckCheckReport($request);
        $this->logDownload('truck checks', $request->query('rows'), $report);

        $status = fn (TruckCheck $check) => match (true) {
            ! $check->hasDeficiencies() => 'No deficiencies',
            $check->isReviewed() => 'Reviewed',
            default => 'Open',
        };

        if ($request->query('rows') === 'checks') {
            return Csv::download(
                "dutyboard-truck-checks-{$report->fileSlug()}.csv",
                ['Date', 'Time', 'Unit', 'Completed by', 'Checklist version', 'Deficiencies', 'Status', 'Reviewed by', 'Reviewed on', 'Review note'],
                $report->checkList()->map(fn (TruckCheck $check) => [
                    $check->submitted_at->toDateString(),
                    $check->submitted_at->format('H:i'),
                    $check->unit->name,
                    $check->user->name,
                    $check->checklistVersion->version,
                    $check->deficiency_count,
                    $status($check),
                    $check->reviewer?->name,
                    $check->reviewed_at?->toDateString(),
                    $check->review_note,
                ]),
            );
        }

        if ($request->query('rows') === 'deficiencies') {
            return Csv::download(
                "dutyboard-truck-check-deficiencies-{$report->fileSlug()}.csv",
                ['Date', 'Time', 'Unit', 'Section', 'Item', 'Note', 'Completed by', 'Status', 'Reviewed by', 'Reviewed on', 'Review note'],
                $report->deficiencies()->map(fn (TruckCheckAnswer $answer) => [
                    $answer->truckCheck->submitted_at->toDateString(),
                    $answer->truckCheck->submitted_at->format('H:i'),
                    $answer->truckCheck->unit->name,
                    $answer->section,
                    $answer->label,
                    $answer->note,
                    $answer->truckCheck->user->name,
                    $status($answer->truckCheck),
                    $answer->truckCheck->reviewer?->name,
                    $answer->truckCheck->reviewed_at?->toDateString(),
                    $answer->truckCheck->review_note,
                ]),
            );
        }

        $rows = $report->byUnit();
        $line = fn (TruckCheckReportRow $row) => [
            $row->unit?->name ?? 'Total',
            $row->checks,
            $row->daysChecked,
            $row->daysWithoutCheck,
            $row->withDeficiencies,
            $row->deficiencies,
            $row->open,
            $row->lastCheckedAt?->format('Y-m-d H:i'),
        ];

        return Csv::download(
            "dutyboard-truck-checks-by-unit-{$report->fileSlug()}.csv",
            ['Unit', 'Checks', 'Days with a check', 'Days without a check', 'Checks with deficiencies', 'Deficiencies', 'Checks still open', 'Last check'],
            [...$rows->map($line), $line(TruckCheckReport::total($rows))],
        );
    }

    /** Record who downloaded which CSV, for which dates and unit. */
    private function logDownload(string $reportName, string $rows, MileageReport|TruckCheckReport $report): void
    {
        AuditLog::record('Downloaded report CSV', $report->unit, array_filter([
            'report' => $reportName,
            'rows' => $rows,
            'from' => $report->from->toDateString(),
            'to' => $report->to->toDateString(),
            'unit' => $report->unit?->name,
        ]));
    }

    private function mileageReport(Request $request): MileageReport
    {
        return new MileageReport(...$this->filters($request));
    }

    private function truckCheckReport(Request $request): TruckCheckReport
    {
        return new TruckCheckReport(...$this->filters($request));
    }

    /**
     * The date range and unit from the form. With no dates, a report covers
     * this month so far.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable, unit: ?Unit}
     */
    private function filters(Request $request): array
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

        return ['from' => $from, 'to' => $to, 'unit' => isset($filters['unit']) ? Unit::find($filters['unit']) : null];
    }
}

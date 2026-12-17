<?php

namespace App\Reports;

use App\Enums\CheckResult;
use App\Models\TruckCheck;
use App\Models\TruckCheckAnswer;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Truck checks by unit for a date range, with deficiencies (A11).
 *
 * For each unit the report counts checks and the days that had at least one
 * check, so a supervisor can see which units went unchecked and on how many
 * days. Days after today aren't counted as missed. A check's day is the day
 * it was submitted, in the agency's time zone (APP_TIMEZONE).
 *
 * Deficiencies are the Fail answers on a check (A5). A check's deficiencies
 * are open until a supervisor marks the check reviewed (A6). The list of
 * open deficiencies isn't limited to the date range: an old Fail nobody has
 * reviewed is still open.
 */
final class TruckCheckReport
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?Unit $unit = null,
    ) {}

    /**
     * The days in the range that can be missed: from the start of the range
     * up to today or the end of the range, whichever comes first.
     */
    public function daysSoFar(): int
    {
        $end = $this->to->min(CarbonImmutable::today());

        return $end->lt($this->from) ? 0 : (int) $this->from->diffInDays($end) + 1;
    }

    /**
     * One row per unit: every unit with a check in the range, plus every unit
     * in service, so a unit that was never checked shows up with 0 rather than
     * going missing. With a unit chosen, just that unit.
     *
     * @return Collection<int, TruckCheckReportRow>
     */
    public function byUnit(): Collection
    {
        $totals = $this->checks()->toBase()
            ->selectRaw('unit_id')
            ->selectRaw('count(*) as checks')
            // submitted_at holds UTC, so turn it into agency time before taking the day.
            ->selectRaw("count(distinct cast((submitted_at at time zone 'UTC') at time zone ? as date)) as days_checked", [date_default_timezone_get()])
            ->selectRaw('count(*) filter (where deficiency_count > 0) as with_deficiencies')
            ->selectRaw('coalesce(sum(deficiency_count), 0) as deficiencies')
            ->selectRaw('count(*) filter (where deficiency_count > 0 and reviewed_at is null) as open')
            ->selectRaw('max(submitted_at) as last_checked_at')
            ->groupBy('unit_id')
            ->get()
            ->keyBy('unit_id');

        $units = $this->unit
            ? collect([$this->unit])
            : Unit::query()
                ->where(fn (Builder $query) => $query->whereKey($totals->keys()->all())->orWhereNull('out_of_service_at'))
                ->orderBy('name')
                ->get();

        $daysSoFar = $this->daysSoFar();

        return $units->map(function (Unit $unit) use ($totals, $daysSoFar) {
            $row = $totals->get($unit->id);
            $daysChecked = (int) ($row->days_checked ?? 0);

            return new TruckCheckReportRow(
                unit: $unit,
                checks: (int) ($row->checks ?? 0),
                daysChecked: $daysChecked,
                daysWithoutCheck: max($daysSoFar - $daysChecked, 0),
                withDeficiencies: (int) ($row->with_deficiencies ?? 0),
                deficiencies: (int) ($row->deficiencies ?? 0),
                open: (int) ($row->open ?? 0),
                lastCheckedAt: isset($row->last_checked_at)
                    ? CarbonImmutable::parse($row->last_checked_at, 'UTC')->setTimezone(date_default_timezone_get())
                    : null,
            );
        })->values();
    }

    /**
     * The totals across every row. Days are counted per unit, so they're
     * added up as unit-days.
     *
     * @param  Collection<int, TruckCheckReportRow>  $rows
     */
    public static function total(Collection $rows): TruckCheckReportRow
    {
        return new TruckCheckReportRow(
            unit: null,
            checks: $rows->sum->checks,
            daysChecked: $rows->sum->daysChecked,
            daysWithoutCheck: $rows->sum->daysWithoutCheck,
            withDeficiencies: $rows->sum->withDeficiencies,
            deficiencies: $rows->sum->deficiencies,
            open: $rows->sum->open,
            lastCheckedAt: $rows->max->lastCheckedAt,
        );
    }

    /**
     * Every check in the report, oldest first, for the checks CSV. Read in
     * batches so a long range doesn't have to fit in memory.
     *
     * @return LazyCollection<int, TruckCheck>
     */
    public function checkList(): LazyCollection
    {
        return $this->checks()
            ->with(['unit', 'user', 'reviewer', 'checklistVersion'])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->lazy(500);
    }

    /**
     * Every Fail answer on a check in the range, oldest first, for the
     * deficiencies CSV.
     *
     * @return LazyCollection<int, TruckCheckAnswer>
     */
    public function deficiencies(): LazyCollection
    {
        return $this->failedAnswers()
            ->whereIn('truck_check_answers.truck_check_id', $this->checks()->select('id'))
            ->lazy(500);
    }

    /**
     * Fail answers on checks no supervisor has reviewed yet, from any date,
     * oldest first. With a unit chosen, just that unit.
     *
     * @return Collection<int, TruckCheckAnswer>
     */
    public function openDeficiencies(): Collection
    {
        return $this->failedAnswers()
            ->whereIn('truck_check_answers.truck_check_id', TruckCheck::query()
                ->needingReview()
                ->when($this->unit, fn (Builder $query, Unit $unit) => $query->where('unit_id', $unit->id))
                ->select('id'))
            ->get();
    }

    /** A short name for the range and unit, used in file names. */
    public function fileSlug(): string
    {
        $slug = $this->from->toDateString().'-to-'.$this->to->toDateString();

        return $this->unit ? $slug.'-'.str($this->unit->name)->slug() : $slug;
    }

    /** @return Builder<TruckCheck> */
    private function checks(): Builder
    {
        return TruckCheck::query()
            ->submittedFrom($this->from->toDateString())
            ->submittedUntil($this->to->toDateString())
            ->when($this->unit, fn (Builder $query, Unit $unit) => $query->where('unit_id', $unit->id));
    }

    /**
     * Fail answers with their check, in the order the checks were submitted
     * and the items were asked.
     *
     * @return Builder<TruckCheckAnswer>
     */
    private function failedAnswers(): Builder
    {
        return TruckCheckAnswer::query()
            ->select('truck_check_answers.*')
            ->join('truck_checks', 'truck_checks.id', '=', 'truck_check_answers.truck_check_id')
            ->where('truck_check_answers.result', CheckResult::Fail->value)
            ->with(['truckCheck.unit', 'truckCheck.user', 'truckCheck.reviewer'])
            ->orderBy('truck_checks.submitted_at')
            ->orderBy('truck_checks.id')
            ->orderBy('truck_check_answers.position');
    }
}

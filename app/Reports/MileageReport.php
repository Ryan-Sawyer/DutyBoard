<?php

namespace App\Reports;

use App\Models\MileageEntry;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Miles by unit for a date range, with totals (A11).
 *
 * The report reads entries as they are now. A corrected entry holds its
 * corrected values, so totals use them with no extra work (decision 0011).
 * Removed duplicates are left out (decision 0012). An entry whose end reading
 * is below its start counts as negative miles, as it does everywhere else,
 * and the report lists those entries so a supervisor can correct them rather
 * than have the totals be quietly wrong (decision 0010).
 */
final class MileageReport
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?Unit $unit = null,
    ) {}

    /**
     * One row per unit: every unit with a run in the range, plus every unit
     * in service, so a unit with no runs shows as 0 instead of going missing.
     * With a unit chosen, just that unit.
     *
     * @return Collection<int, MileageReportRow>
     */
    public function byUnit(): Collection
    {
        $totals = $this->entries()->toBase()
            ->selectRaw('unit_id')
            ->selectRaw('count(*) as runs')
            ->selectRaw('coalesce(sum(end_odometer - start_odometer), 0) as miles')
            ->selectRaw('count(*) filter (where exists (select 1 from mileage_corrections where mileage_corrections.mileage_entry_id = mileage_entries.id)) as corrected')
            ->selectRaw('count(*) filter (where warnings is not null) as with_warnings')
            ->selectRaw('count(*) filter (where end_odometer < start_odometer) as end_below_start')
            ->groupBy('unit_id')
            ->get()
            ->keyBy('unit_id');

        $units = $this->unit
            ? collect([$this->unit])
            : Unit::query()
                ->where(fn (Builder $query) => $query->whereKey($totals->keys()->all())->orWhereNull('out_of_service_at'))
                ->orderBy('name')
                ->get();

        return $units->map(function (Unit $unit) use ($totals) {
            $row = $totals->get($unit->id);

            return new MileageReportRow(
                unit: $unit,
                runs: (int) ($row->runs ?? 0),
                miles: (int) ($row->miles ?? 0),
                corrected: (int) ($row->corrected ?? 0),
                withWarnings: (int) ($row->with_warnings ?? 0),
                endBelowStart: (int) ($row->end_below_start ?? 0),
            );
        })->values();
    }

    /**
     * The totals across every row.
     *
     * @param  Collection<int, MileageReportRow>  $rows
     */
    public static function total(Collection $rows): MileageReportRow
    {
        return new MileageReportRow(
            unit: null,
            runs: $rows->sum->runs,
            miles: $rows->sum->miles,
            corrected: $rows->sum->corrected,
            withWarnings: $rows->sum->withWarnings,
            endBelowStart: $rows->sum->endBelowStart,
        );
    }

    /**
     * Every run in the report, oldest first, for the runs CSV. Read in
     * batches so a long range doesn't have to fit in memory.
     *
     * @return LazyCollection<int, MileageEntry>
     */
    public function runs(): LazyCollection
    {
        return $this->entries()
            ->with(['unit', 'user', 'crew'])
            ->withCount('corrections')
            ->orderBy('run_date')
            ->orderBy('id')
            ->lazy(500);
    }

    /**
     * Runs whose end reading is below the start. They count as negative
     * miles until a supervisor corrects them.
     *
     * @return Collection<int, MileageEntry>
     */
    public function runsWithEndBelowStart(): Collection
    {
        return $this->entries()
            ->whereColumn('end_odometer', '<', 'start_odometer')
            ->with('unit')
            ->orderBy('run_date')
            ->orderBy('id')
            ->get();
    }

    /** A short name for the range and unit, used in file names. */
    public function fileSlug(): string
    {
        $slug = $this->from->toDateString().'-to-'.$this->to->toDateString();

        return $this->unit ? $slug.'-'.str($this->unit->name)->slug() : $slug;
    }

    /** @return Builder<MileageEntry> */
    private function entries(): Builder
    {
        return MileageEntry::query()
            ->notRemoved()
            ->whereDate('run_date', '>=', $this->from->toDateString())
            ->whereDate('run_date', '<=', $this->to->toDateString())
            ->when($this->unit, fn (Builder $query, Unit $unit) => $query->where('unit_id', $unit->id));
    }
}

<?php

namespace App\Reports;

use App\Models\Unit;
use Carbon\CarbonImmutable;

/** One unit's line in the truck check report, or the total line when there's no unit. */
final class TruckCheckReportRow
{
    public function __construct(
        public readonly ?Unit $unit,
        public readonly int $checks,
        public readonly int $daysChecked,
        public readonly int $daysWithoutCheck,
        public readonly int $withDeficiencies,
        public readonly int $deficiencies,
        public readonly int $open,
        public readonly ?CarbonImmutable $lastCheckedAt = null,
    ) {}
}

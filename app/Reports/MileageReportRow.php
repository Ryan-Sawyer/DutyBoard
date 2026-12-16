<?php

namespace App\Reports;

use App\Models\Unit;

/** One unit's line in the mileage report, or the total line when there's no unit. */
final class MileageReportRow
{
    public function __construct(
        public readonly ?Unit $unit,
        public readonly int $runs,
        public readonly int $miles,
        public readonly int $corrected,
        public readonly int $withWarnings,
        public readonly int $endBelowStart,
    ) {}
}

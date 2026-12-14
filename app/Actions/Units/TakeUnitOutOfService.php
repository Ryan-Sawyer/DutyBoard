<?php

namespace App\Actions\Units;

use App\Models\AuditLog;
use App\Models\Unit;

/**
 * Takes a unit out of service, for example for repairs.
 *
 * An out-of-service unit stays in the records with all its history. It just
 * stops appearing on new truck checks and schedules until it's back in service.
 */
class TakeUnitOutOfService
{
    public function handle(Unit $unit): void
    {
        // Already out of service: keep the original date rather than resetting it.
        if (! $unit->isInService()) {
            return;
        }

        $unit->forceFill(['out_of_service_at' => now()])->save();

        AuditLog::record('Took unit out of service', $unit);
    }
}

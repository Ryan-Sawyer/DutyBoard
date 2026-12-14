<?php

namespace App\Actions\Units;

use App\Models\AuditLog;
use App\Models\Unit;

/** Puts an out-of-service unit back in service. */
class ReturnUnitToService
{
    public function handle(Unit $unit): void
    {
        if ($unit->isInService()) {
            return;
        }

        $unit->forceFill(['out_of_service_at' => null])->save();

        AuditLog::record('Returned unit to service', $unit);
    }
}

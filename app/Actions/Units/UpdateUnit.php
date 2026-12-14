<?php

namespace App\Actions\Units;

use App\Models\AuditLog;
use App\Models\Unit;

/** An administrator changes a unit's name, description, or station. */
class UpdateUnit
{
    /** @param array{name: string, description?: string|null, station_id: int|string} $input */
    public function handle(Unit $unit, array $input): Unit
    {
        $unit->fill([
            'station_id' => $input['station_id'],
            'name' => $input['name'],
            'description' => $input['description'] ?? null,
        ]);
        $changed = array_keys($unit->getDirty());
        $unit->save();

        AuditLog::record('Updated unit', $unit, ['changed' => $changed]);

        return $unit;
    }
}

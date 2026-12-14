<?php

namespace App\Actions\Units;

use App\Models\AuditLog;
use App\Models\Station;
use App\Models\Unit;

/**
 * An administrator adds a unit (a truck) to the agency.
 *
 * A new install has no stations yet. In that case the form asks for the
 * station's name, and the first station is created along with the unit.
 */
class CreateUnit
{
    /** @param array{name: string, description?: string|null, station_id?: int|string|null, station_name?: string|null} $input */
    public function handle(array $input): Unit
    {
        $stationId = $input['station_id'] ?? null;

        if (! $stationId) {
            $station = Station::create(['name' => $input['station_name']]);
            AuditLog::record('Created station', $station, ['name' => $station->name]);
            $stationId = $station->id;
        }

        $unit = Unit::create([
            'station_id' => $stationId,
            'name' => $input['name'],
            'description' => $input['description'] ?? null,
        ]);

        AuditLog::record('Created unit', $unit, [
            'name' => $unit->name,
            'station_id' => $unit->station_id,
        ]);

        return $unit;
    }
}

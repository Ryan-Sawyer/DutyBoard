<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A truck: an ambulance, an engine, a squad. */
#[Fillable(['station_id', 'name', 'description'])]
class Unit extends Model
{
    use HasFactory, StoresTimesInUtc;

    protected function casts(): array
    {
        return ['out_of_service_at' => 'datetime'];
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /** @return HasMany<TruckCheck, $this> */
    public function truckChecks(): HasMany
    {
        return $this->hasMany(TruckCheck::class);
    }

    /** @return HasOne<TruckCheck, $this> */
    public function latestTruckCheck(): HasOne
    {
        return $this->hasOne(TruckCheck::class)->latestOfMany('submitted_at');
    }

    /** @return HasMany<MileageEntry, $this> */
    public function mileageEntries(): HasMany
    {
        return $this->hasMany(MileageEntry::class);
    }

    /**
     * The unit's latest run mileage entry, leaving out removed duplicates.
     * Its end reading is the unit's current odometer.
     *
     * @return HasOne<MileageEntry, $this>
     */
    public function latestMileageEntry(): HasOne
    {
        return $this->hasOne(MileageEntry::class)->ofMany(
            ['run_date' => 'max', 'id' => 'max'],
            fn ($query) => $query->whereNull('removed_at'),
        );
    }

    public function isInService(): bool
    {
        return $this->out_of_service_at === null;
    }

    /** @param Builder<Unit> $query */
    public function scopeInService(Builder $query): void
    {
        $query->whereNull('out_of_service_at');
    }
}

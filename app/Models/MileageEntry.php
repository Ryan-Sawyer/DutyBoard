<?php

namespace App\Models;

use App\Enums\MileageWarning;
use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A run mileage entry: one unit's start and end odometer for one run (A7).
 *
 * Once saved, an entry is locked. The only way to change it is a supervisor
 * correction (A8), made with App\Actions\Mileage\CorrectRunMileage. The
 * entry then holds the corrected values, and each correction is kept as a
 * MileageCorrection row with the values before and after, so the original
 * entry can always be seen. Entries are never deleted. See decision 0011.
 *
 * A run logged twice can be removed by an administrator, with
 * App\Actions\Mileage\RemoveDuplicateRun. The row stays, with its run number,
 * readings, warnings, and crew cleared, and records who removed it, when, and
 * why. Removed runs are left out of lists, odometer checks, and totals. See
 * decision 0012.
 *
 * The warnings column holds the warnings for the current readings. They're
 * the ones the crew confirmed until a correction checks the readings again.
 */
#[Fillable([
    'unit_id', 'user_id', 'run_date', 'run_number', 'start_odometer', 'end_odometer',
    'previous_end_odometer', 'warnings', 'entered_at',
])]
class MileageEntry extends Model
{
    use StoresTimesInUtc;

    /** True only while a correction is being saved. */
    private static bool $correcting = false;

    protected function casts(): array
    {
        return [
            'run_date' => 'date',
            'start_odometer' => 'integer',
            'end_odometer' => 'integer',
            'previous_end_odometer' => 'integer',
            'warnings' => 'array',
            'entered_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            if (! self::$correcting) {
                throw new LogicException('Mileage entries can only be changed by a correction.');
            }
        });
        static::deleting(fn () => throw new LogicException('Mileage entries cannot be deleted.'));
    }

    /**
     * Run a change to saved entries as part of a correction. Only
     * App\Actions\Mileage\CorrectRunMileage should call this.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    public static function whileCorrecting(callable $change): mixed
    {
        self::$correcting = true;

        try {
            return $change();
        } finally {
            self::$correcting = false;
        }
    }

    /**
     * Miles driven on the run. Negative when the end reading is below the
     * start. Null for a removed duplicate, which has no readings.
     */
    public function miles(): ?int
    {
        if (is_null($this->start_odometer) || is_null($this->end_odometer)) {
            return null;
        }

        return $this->end_odometer - $this->start_odometer;
    }

    /** True once an administrator has removed this run as a duplicate (decision 0012). */
    public function isRemoved(): bool
    {
        return ! is_null($this->removed_at);
    }

    /**
     * Runs that count: everything except removed duplicates.
     *
     * @param  Builder<MileageEntry>  $query
     */
    public function scopeNotRemoved(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /** @param Builder<MileageEntry> $query */
    public function scopeRemoved(Builder $query): void
    {
        $query->whereNotNull('removed_at');
    }

    /** @return list<MileageWarning> */
    public function warningList(): array
    {
        return array_map(fn (string $warning) => MileageWarning::from($warning), $this->warnings ?? []);
    }

    public function hasWarnings(): bool
    {
        return ! empty($this->warnings);
    }

    /** @param Builder<MileageEntry> $query */
    public function scopeWithWarnings(Builder $query): void
    {
        $query->whereNotNull('warnings');
    }

    /**
     * The unit's latest entry on or before a date, newest first. Its end
     * reading is where the next run should start.
     *
     * @param  Builder<MileageEntry>  $query
     */
    public function scopeLatestForUnit(Builder $query, Unit $unit, string $onOrBefore): void
    {
        $query->where('unit_id', $unit->id)
            ->whereNull('removed_at')
            ->whereDate('run_date', '<=', $onOrBefore)
            ->orderByDesc('run_date')
            ->orderByDesc('id');
    }

    /**
     * A unit's entries that come before a place in its history: an earlier
     * run date, or the same date and saved earlier. Newest first. Removed
     * duplicates aren't part of the history.
     *
     * @param  Builder<MileageEntry>  $query
     */
    public function scopeBeforeInUnit(Builder $query, int $unitId, string $runDate, int $entryId): void
    {
        $query->where('unit_id', $unitId)
            ->whereNull('removed_at')
            ->where(fn (Builder $query) => $query->whereDate('run_date', '<', $runDate)
                ->orWhere(fn (Builder $query) => $query->whereDate('run_date', $runDate)->where('id', '<', $entryId)))
            ->orderByDesc('run_date')
            ->orderByDesc('id');
    }

    /**
     * A unit's entries that come after a place in its history: a later run
     * date, or the same date and saved later. Oldest first. Removed
     * duplicates aren't part of the history.
     *
     * @param  Builder<MileageEntry>  $query
     */
    public function scopeAfterInUnit(Builder $query, int $unitId, string $runDate, int $entryId): void
    {
        $query->where('unit_id', $unitId)
            ->whereNull('removed_at')
            ->where(fn (Builder $query) => $query->whereDate('run_date', '>', $runDate)
                ->orWhere(fn (Builder $query) => $query->whereDate('run_date', $runDate)->where('id', '>', $entryId)))
            ->orderBy('run_date')
            ->orderBy('id');
    }

    /** @param Builder<MileageEntry> $query */
    public function scopeCorrected(Builder $query): void
    {
        $query->whereHas('corrections');
    }

    public function isCorrected(): bool
    {
        if ($this->relationLoaded('corrections')) {
            return $this->corrections->isNotEmpty();
        }

        return isset($this->corrections_count)
            ? $this->corrections_count > 0
            : $this->corrections()->exists();
    }

    /**
     * Supervisor corrections, oldest first. The first one holds the values
     * the crew originally entered.
     *
     * @return HasMany<MileageCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(MileageCorrection::class)->orderBy('id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Who entered it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The administrator who removed this run as a duplicate.
     *
     * @return BelongsTo<User, $this>
     */
    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function crew(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'mileage_entry_crew')->orderBy('name');
    }
}

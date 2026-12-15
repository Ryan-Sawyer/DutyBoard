<?php

namespace App\Models;

use App\Enums\MileageWarning;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

/**
 * A run mileage entry: one unit's start and end odometer for one run (A7).
 *
 * Once saved, an entry is locked. Supervisor corrections, which keep the
 * original value and the reason (A8), come in their own change.
 */
#[Fillable([
    'unit_id', 'user_id', 'run_date', 'run_number', 'start_odometer', 'end_odometer',
    'previous_end_odometer', 'warnings', 'entered_at',
])]
class MileageEntry extends Model
{
    protected function casts(): array
    {
        return [
            'run_date' => 'date',
            'start_odometer' => 'integer',
            'end_odometer' => 'integer',
            'previous_end_odometer' => 'integer',
            'warnings' => 'array',
            'entered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mileage entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Mileage entries cannot be deleted.'));
    }

    /** Miles driven on the run. Negative when the end reading is below the start. */
    public function miles(): int
    {
        return $this->end_odometer - $this->start_odometer;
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
            ->whereDate('run_date', '<=', $onOrBefore)
            ->orderByDesc('run_date')
            ->orderByDesc('id');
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

    /** @return BelongsToMany<User, $this> */
    public function crew(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'mileage_entry_crew')->orderBy('name');
    }
}

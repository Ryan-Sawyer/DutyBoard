<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A submitted truck check: which unit, who did it, when, and every answer.
 *
 * A submitted check is locked (A5). The only change allowed afterwards is a
 * supervisor marking its deficiencies reviewed (A6), and that happens once.
 */
#[Fillable(['unit_id', 'user_id', 'checklist_template_version_id', 'deficiency_count', 'submitted_at'])]
class TruckCheck extends Model
{
    use StoresTimesInUtc;

    /** The only columns a review may set. Everything else is fixed at submission. */
    private const REVIEW_COLUMNS = ['reviewed_at', 'reviewed_by', 'review_note', 'updated_at'];

    protected function casts(): array
    {
        return [
            'deficiency_count' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TruckCheck $check) {
            $locked = array_diff(array_keys($check->getDirty()), self::REVIEW_COLUMNS);

            if ($locked !== [] || $check->getOriginal('reviewed_at') !== null) {
                throw new LogicException('Submitted truck checks cannot be changed.');
            }
        });

        static::deleting(fn () => throw new LogicException('Submitted truck checks cannot be deleted.'));
    }

    public function hasDeficiencies(): bool
    {
        return $this->deficiency_count > 0;
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }

    /** True when the check has deficiencies that no supervisor has reviewed yet. */
    public function needsReview(): bool
    {
        return $this->hasDeficiencies() && ! $this->isReviewed();
    }

    /** @param Builder<TruckCheck> $query */
    public function scopeWithDeficiencies(Builder $query): void
    {
        $query->where('deficiency_count', '>', 0);
    }

    /** @param Builder<TruckCheck> $query */
    public function scopeNeedingReview(Builder $query): void
    {
        $query->where('deficiency_count', '>', 0)->whereNull('reviewed_at');
    }

    /**
     * Checks submitted on or after the start of a day, in the agency's time
     * zone. The day is a date such as 2026-12-16.
     *
     * @param  Builder<TruckCheck>  $query
     */
    public function scopeSubmittedFrom(Builder $query, string $day): void
    {
        $query->where('submitted_at', '>=', Carbon::parse($day)->startOfDay());
    }

    /**
     * Checks submitted before the end of a day, in the agency's time zone, so
     * a check at 7:30 PM in Chicago counts on its own day, not the next.
     *
     * @param  Builder<TruckCheck>  $query
     */
    public function scopeSubmittedUntil(Builder $query, string $day): void
    {
        $query->where('submitted_at', '<', Carbon::parse($day)->addDay()->startOfDay());
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ChecklistTemplateVersion, $this> */
    public function checklistVersion(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplateVersion::class, 'checklist_template_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<TruckCheckAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(TruckCheckAnswer::class)->orderBy('position');
    }
}

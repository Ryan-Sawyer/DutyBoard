<?php

namespace App\Models;

use App\Enums\ChecklistItemType;
use App\Enums\CheckResult;
use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One answered item on a submitted truck check.
 *
 * The section, label, and type are copied from the checklist when the check
 * is submitted, so the record shows the question exactly as it was asked.
 * Answers are never changed or deleted.
 */
#[Fillable(['truck_check_id', 'position', 'section', 'label', 'type', 'result', 'value', 'note'])]
class TruckCheckAnswer extends Model
{
    use StoresTimesInUtc;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'type' => ChecklistItemType::class,
            'result' => CheckResult::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Truck check answers cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Truck check answers cannot be deleted.'));
    }

    public function isFail(): bool
    {
        return $this->result === CheckResult::Fail;
    }

    /** The answer as it's shown on screen: "Pass", "Fail", "N/A", or the value entered. */
    public function displayAnswer(): string
    {
        return $this->result?->label() ?? (string) $this->value;
    }

    /** @return BelongsTo<TruckCheck, $this> */
    public function truckCheck(): BelongsTo
    {
        return $this->belongsTo(TruckCheck::class);
    }
}

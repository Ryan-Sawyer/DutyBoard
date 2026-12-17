<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One supervisor correction to a run mileage entry (A8): what changed, from
 * what, to what, who made it, when, and why.
 *
 * Corrections are append-only, like the audit log. They can be added but
 * never changed or deleted, so an entry's first correction always shows what
 * the crew originally entered. Make them with
 * App\Actions\Mileage\CorrectRunMileage. See decision 0011.
 *
 * Removing a duplicate run (decision 0012) also adds one, marked
 * removes_duplicate, holding the values the removal cleared.
 */
#[Fillable(['mileage_entry_id', 'user_id', 'reason', 'field_changes', 'removes_duplicate'])]
class MileageCorrection extends Model
{
    use StoresTimesInUtc;

    // Rows never change, so there's created_at but no updated_at.
    const UPDATED_AT = null;

    /** The fields a correction can change, with the label shown for each, in order. */
    public const FIELDS = [
        'unit_id' => 'Unit',
        'run_date' => 'Date of the run',
        'run_number' => 'Run number',
        'start_odometer' => 'Start odometer',
        'end_odometer' => 'End odometer',
        'crew' => 'Crew',
        'warnings' => 'Warnings',
    ];

    protected function casts(): array
    {
        return [
            'field_changes' => 'array',
            'removes_duplicate' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mileage corrections cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Mileage corrections cannot be deleted.'));
    }

    /**
     * The fields this correction changed, in form order.
     *
     * @return list<string>
     */
    public function changedFields(): array
    {
        return array_values(array_filter(array_keys(self::FIELDS), fn (string $field) => array_key_exists($field, $this->field_changes)));
    }

    /** @return BelongsTo<MileageEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(MileageEntry::class, 'mileage_entry_id');
    }

    /**
     * Who made the correction.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

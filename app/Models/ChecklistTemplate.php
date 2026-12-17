<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The checklist crews work through on a truck check.
 *
 * The items themselves live in versions (ChecklistTemplateVersion). Each
 * saved change adds a version, and new checks use the latest one.
 *
 * An agency has one checklist today. The table allows more, such as
 * separate ambulance and engine checklists, without a migration later.
 */
#[Fillable(['name'])]
class ChecklistTemplate extends Model
{
    use StoresTimesInUtc;

    /** The agency's truck check checklist, or null before an administrator sets one up. */
    public static function current(): ?self
    {
        return self::orderBy('id')->first();
    }

    /** @return HasMany<ChecklistTemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ChecklistTemplateVersion::class);
    }

    /** @return HasOne<ChecklistTemplateVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ChecklistTemplateVersion::class)->latestOfMany('version');
    }
}

<?php

namespace App\Http\Requests;

use App\Models\MileageEntry;
use Illuminate\Validation\Rule;

/**
 * A supervisor's correction to a run mileage entry (A8): the same fields as
 * the entry, plus the reason for the correction.
 */
class MileageCorrectionRequest extends MileageEntryRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('correct', $this->route('mileageEntry'));
    }

    public function rules(): array
    {
        /** @var MileageEntry $entry */
        $entry = $this->route('mileageEntry');
        $crewIds = $entry->crew()->pluck('users.id')->all();

        return [
            ...parent::rules(),
            // Any unit, including one out of service now, so past runs can be
            // corrected.
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            // Active people, or people already on the crew whose account has
            // since been deactivated.
            'crew.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where(
                fn ($query) => $query->whereNull('deactivated_at')->orWhereIn('id', $crewIds)
            )],
            'reason' => ['required', 'string', 'max:1000'],
            'seen_corrections' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'unit_id.exists' => 'Choose the unit.',
            'reason.required' => 'Say why the entry is being corrected, such as "End reading typed wrong, checked against the dashboard".',
            'reason.max' => 'Keep the reason to 1,000 characters.',
        ];
    }
}

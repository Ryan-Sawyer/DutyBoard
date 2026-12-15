<?php

namespace App\Http\Requests;

use App\Models\MileageEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A run mileage entry, as a crew member enters it (A7). */
class MileageEntryRequest extends FormRequest
{
    /** The highest odometer reading accepted, in whole miles. */
    public const MAX_ODOMETER = 9_999_999;

    public function authorize(): bool
    {
        return $this->user()->can('create', MileageEntry::class);
    }

    public function rules(): array
    {
        return [
            // Out-of-service units don't get new entries.
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('out_of_service_at')],
            'run_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'run_number' => ['required', 'string', 'max:30'],
            'start_odometer' => ['required', 'integer', 'between:0,'.self::MAX_ODOMETER],
            'end_odometer' => ['required', 'integer', 'between:0,'.self::MAX_ODOMETER],
            'crew' => ['required', 'array', 'min:1'],
            // Only people with an active account can be on the run.
            'crew.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'confirm_readings' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'unit_id.required' => 'Choose the unit.',
            'unit_id.exists' => "That unit is out of service, so mileage can't be entered for it.",
            'run_date.required' => 'Enter the date of the run.',
            'run_date.date_format' => 'Enter the date of the run.',
            'run_date.before_or_equal' => "The run date can't be in the future.",
            'run_number.required' => 'Enter the run number.',
            'run_number.max' => 'Keep the run number to 30 characters.',
            'start_odometer.required' => 'Enter the start odometer reading.',
            'end_odometer.required' => 'Enter the end odometer reading.',
            '*.integer' => 'Enter whole miles, with no decimals.',
            '*.between' => 'Enter a reading between 0 and 9,999,999.',
            'crew.required' => 'Choose who was on the run.',
            'crew.min' => 'Choose who was on the run.',
            'crew.*.exists' => 'Someone chosen for the crew no longer has an active account.',
        ];
    }
}

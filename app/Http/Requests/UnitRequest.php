<?php

namespace App\Http\Requests;

use App\Models\Station;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The unit form an administrator fills in to add or edit a unit. */
class UnitRequest extends FormRequest
{
    /**
     * Only administrators can add or edit units (App\Policies\UnitPolicy).
     * Checked before validation, so others get "forbidden", not form errors.
     */
    public function authorize(): bool
    {
        $unit = $this->route('unit');

        return $unit
            ? $this->user()->can('update', $unit)
            : $this->user()->can('create', Unit::class);
    }

    public function rules(): array
    {
        $unit = $this->route('unit');

        // Until the agency has a station, the form asks for the first
        // station's name instead of offering a list to pick from.
        $hasStations = Station::exists();

        return [
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('units', 'name')->ignore($unit),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'station_id' => [Rule::requiredIf($hasStations), 'nullable', 'integer', Rule::exists('stations', 'id')],
            'station_name' => [Rule::requiredIf(! $hasStations), 'nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the unit a name or number, such as "Medic 1".',
            'name.unique' => 'Another unit already has that name.',
            'station_id.required' => 'Choose the station this unit is based at.',
            'station_name.required' => 'Name the station this unit is based at.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\ChecklistItemType;
use App\Enums\CheckResult;
use App\Models\ChecklistTemplateVersion;
use App\Models\TruckCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A completed truck check, as a crew member submits it (A5).
 *
 * The rules for each item come from the checklist version the form was
 * opened with, so a check started before the checklist changed is still
 * checked against the items it shows.
 */
class TruckCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', TruckCheck::class);
    }

    public function rules(): array
    {
        $rules = [
            // Out-of-service units don't appear on new truck checks (A3).
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('out_of_service_at')],
            'checklist_template_version_id' => ['required', 'integer', Rule::exists('checklist_template_versions', 'id')],
            'answers' => ['array'],
        ];

        $version = ChecklistTemplateVersion::find($this->integer('checklist_template_version_id'));

        foreach ($version?->items() ?? [] as $item) {
            $key = "answers.{$item['position']}";

            $rules += match ($item['type']) {
                ChecklistItemType::PassFail => [
                    "{$key}.result" => ['required', Rule::enum(CheckResult::class)],
                    // A Fail needs a note so the supervisor knows what to fix.
                    "{$key}.note" => ["required_if:{$key}.result,fail", 'nullable', 'string', 'max:500'],
                ],
                ChecklistItemType::Number => [
                    "{$key}.value" => ['required', 'numeric', 'between:-999999999,999999999'],
                ],
                ChecklistItemType::Text => [
                    "{$key}.value" => ['required', 'string', 'max:255'],
                ],
            };
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'unit_id.required' => 'Choose the unit you checked.',
            'unit_id.exists' => "That unit is out of service, so it can't be checked.",
            'checklist_template_version_id.*' => 'The checklist has changed. Reload the page and start the check again.',
            'answers.*.result.required' => 'Choose Pass, Fail, or N/A.',
            'answers.*.result.enum' => 'Choose Pass, Fail, or N/A.',
            'answers.*.note.required_if' => 'A Fail needs a note so the supervisor knows what to fix.',
            'answers.*.note.max' => 'Keep the note to 500 characters.',
            'answers.*.value.required' => 'Enter an answer.',
            'answers.*.value.numeric' => 'Enter a number.',
            'answers.*.value.between' => 'Enter a smaller number.',
            'answers.*.value.max' => 'Keep the answer to 255 characters.',
        ];
    }
}

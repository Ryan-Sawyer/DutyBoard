<?php

namespace App\Http\Requests;

use App\Enums\ChecklistItemType;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The checklist editor an administrator saves (A4). */
class ChecklistRequest extends FormRequest
{
    /** Only administrators can change the checklist (App\Policies\ChecklistTemplatePolicy). */
    public function authorize(): bool
    {
        return $this->user()->can('update', ChecklistTemplate::class);
    }

    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.section' => ['nullable', 'string', 'max:60'],
            'rows.*.label' => ['nullable', 'string', 'max:120'],
            'rows.*.type' => ['nullable', 'required_with:rows.*.label', Rule::enum(ChecklistItemType::class)],
            'rows.*.remove' => ['nullable', 'boolean'],
        ];
    }

    /** Rules about the checklist as a whole, checked once each row is valid. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $sections = ChecklistTemplateVersion::sectionsFromRows($this->input('rows', []));

                if ($sections === []) {
                    $validator->errors()->add('rows', 'The checklist needs at least one item.');

                    return;
                }

                // Two items with the same name in one section would be impossible
                // to tell apart on a check or in a report.
                foreach ($sections as $section) {
                    $seen = [];

                    foreach ($section['items'] as $item) {
                        $key = mb_strtolower($item['label']);

                        if (($seen[$key] ?? 0) === 1) {
                            $validator->errors()->add('rows', "\"{$item['label']}\" is in {$section['name']} twice. Give each item a different name.");
                        }

                        $seen[$key] = ($seen[$key] ?? 0) + 1;
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.type.required_with' => 'Choose how this item is answered.',
            'rows.*.label.max' => 'Keep item names to 120 characters.',
            'rows.*.section.max' => 'Keep section names to 60 characters.',
        ];
    }
}

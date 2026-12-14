<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A supervisor's review of a check's deficiencies (A6). */
class TruckCheckReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('truckCheck'));
    }

    public function rules(): array
    {
        return ['review_note' => ['required', 'string', 'max:1000']];
    }

    public function messages(): array
    {
        return [
            'review_note.required' => 'Say what was done about the deficiencies, such as "Bulb replaced".',
            'review_note.max' => 'Keep the note to 1,000 characters.',
        ];
    }
}

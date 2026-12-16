<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An administrator removes a run that was logged twice, with a reason (decision 0012). */
class DuplicateRemovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('removeDuplicate', $this->route('mileageEntry'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Say why this run is a duplicate, such as "Same run entered twice, run 1041 at 14:02 is the one to keep".',
            'reason.max' => 'Keep the reason to 1,000 characters.',
        ];
    }
}

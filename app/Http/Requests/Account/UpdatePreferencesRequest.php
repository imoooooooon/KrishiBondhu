<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/** The preferences form (F24). The route already requires a signed-in user, who can only change their own account. */
class UpdatePreferencesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'low_data_mode' => ['required', 'boolean'],
        ];
    }
}

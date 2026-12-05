<?php

namespace App\Http\Requests\BreedingChecks;

use App\Models\Cattle;
use App\Services\BreedingCheckService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Check family records" (POST breeding-check.store). F9. Only the input SHAPE is checked here: which cow, which sire
 * mode, a bull id or an external reference. Whether the cow and bull really are this farmer's eligible animals is
 * decided by BreedingCheckService::resolvePair on the server (a foreign id gets the same message as a wrong choice).
 */
class BreedingCheckRequest extends FormRequest
{
    /** The farmer's own herd (the Farmer role, like the cattle pages). */
    public function authorize(): bool
    {
        return $this->user()->can('create', Cattle::class);
    }

    public function rules(): array
    {
        return [
            'cow_id' => ['required', 'integer', 'min:1'],
            'sire_mode' => ['required', 'string', Rule::in([BreedingCheckService::SIRE_LINKED, BreedingCheckService::SIRE_EXTERNAL])],
            // Only the field of the chosen mode is used; the other one is ignored even if sent.
            'sire_id' => ['exclude_unless:sire_mode,'.BreedingCheckService::SIRE_LINKED, 'required', 'integer', 'min:1'],
            'sire_reference' => ['exclude_unless:sire_mode,'.BreedingCheckService::SIRE_EXTERNAL, 'required', 'string', 'min:2', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'cow_id.required' => __('Choose one of your active cows.'),
            'sire_mode.required' => __('Choose a recorded bull or enter an external bull or semen reference.'),
            'sire_mode.in' => __('Choose a recorded bull or enter an external bull or semen reference.'),
            'sire_id.required' => __('Choose one of your recorded bulls.'),
            'sire_reference.required' => __('Enter the bull’s name or the semen reference.'),
        ];
    }

    public function attributes(): array
    {
        return ['sire_reference' => __('external bull or semen reference')];
    }
}

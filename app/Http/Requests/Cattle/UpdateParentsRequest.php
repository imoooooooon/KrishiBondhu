<?php

namespace App\Http\Requests\Cattle;

use App\Models\Cattle;
use App\Services\LineageService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Route cattle.parents.update (PUT), F8 spec §9. Both slots are always sent, each with one action:
 * keep (no change), link (an animal from this herd: chosen in the list OR typed as a KB ID), external
 * (the farmer's own text, e.g. a semen ID) or clear. Only the fields of the chosen action are used.
 * Who owns which animal, sex, birth order and loops are checked by LineageService on current data under a lock.
 */
class UpdateParentsRequest extends FormRequest
{
    /** Owner only: a non-farmer gets 403, another farmer 404 (CattlePolicy). Runs before validation. */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->cattle());
    }

    public function rules(): array
    {
        $rules = ['version' => ['required', 'integer', 'min:1']];
        foreach (Cattle::PARENT_SLOTS as $slot) {
            $rules += [
                $slot.'_action' => ['required', 'string', Rule::in(LineageService::ACTIONS)],
                $slot.'_id' => ['nullable', 'integer', 'min:1'],
                $slot.'_kb_id' => ['nullable', 'string', 'max:40'],
                $slot.'_details' => ['nullable', 'string', 'max:300'],
            ];
        }

        return $rules;
    }

    /** Errors are shown per slot, so put field errors under "mother" / "father". */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (Cattle::PARENT_SLOTS as $slot) {
                foreach ([$slot.'_id', $slot.'_kb_id', $slot.'_details'] as $field) {
                    foreach ($validator->errors()->get($field) as $message) {
                        $validator->errors()->add($slot, $message);
                    }
                }
            }
        }];
    }

    /** @return array{action: string, cattle_id: ?int, kb_id: ?string, details: ?string} only the fields of the chosen action */
    public function slot(string $slot): array
    {
        $action = $this->validated($slot.'_action');
        $id = $this->validated($slot.'_id');

        return [
            'action' => $action,
            'cattle_id' => $action === 'link' && $id !== null ? (int) $id : null,
            'kb_id' => $action === 'link' ? $this->validated($slot.'_kb_id') : null,
            'details' => $action === 'external' ? $this->validated($slot.'_details') : null,
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function cattle(): Cattle
    {
        return $this->route('cattle');
    }

    public function messages(): array
    {
        return [
            'version.required' => __('This page is out of date. Open the family tree again.'),
            'mother_action.required' => __('Choose what to do with the mother.'),
            'father_action.required' => __('Choose what to do with the father.'),
            'mother_action.in' => __('Choose what to do with the mother.'),
            'father_action.in' => __('Choose what to do with the father.'),
            'mother_id.integer' => __('Choose an available animal from your herd.'),
            'father_id.integer' => __('Choose an available animal from your herd.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'mother_details' => __('mother details'), 'father_details' => __('father details'),
            'mother_kb_id' => __('KB ID'), 'father_kb_id' => __('KB ID'),
        ];
    }
}

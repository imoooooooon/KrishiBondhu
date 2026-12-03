<?php

namespace App\Http\Requests\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Services\CropListingPhotoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Check an animal" form (route guidance.animal-health.store). F17.
 *
 * Every choice is checked against the model's saved codes. Ticked symptoms must come from the approved checklist
 * (AnimalHealthRecord::SYMPTOMS); not ticking a symptom only means "not reported", never "absent".
 * The photo is optional and follows the project's photo rule (JPG or PNG, 5 MB, same as F1, F6, F15 and F16).
 * The owner, urgency, status, AI answer and photo path are never read from the form.
 */
class StoreAnimalHealthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', AnimalHealthRecord::class);
    }

    public function rules(): array
    {
        $side = CropListingPhotoService::MAX_SIDE;
        $codes = fn (array $choices) => Rule::in(array_keys($choices));

        return [
            'submission_token' => ['required', 'uuid'],
            'species' => ['required', $codes(AnimalHealthRecord::SPECIES)],
            'animal_label' => ['nullable', 'string', 'max:60'],
            'age_group' => ['required', $codes(AnimalHealthRecord::AGE_GROUPS)],
            // No box ticked: the browser sends nothing at all. Never more items than the checklist has.
            'symptoms' => ['nullable', 'array', 'list', 'max:'.count(AnimalHealthRecord::SYMPTOMS)],
            'symptoms.*' => ['string', 'distinct', $codes(AnimalHealthRecord::SYMPTOMS)],
            'symptom_duration' => ['required', $codes(AnimalHealthRecord::DURATIONS)],
            'eating' => ['required', $codes(AnimalHealthRecord::EATING)],
            'drinking' => ['required', $codes(AnimalHealthRecord::DRINKING)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'photo' => [
                'nullable', 'bail', 'file', 'max:'.CropListingPhotoService::MAX_KILOBYTES,
                'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png',
                "dimensions:max_width={$side},max_height={$side}",
            ],
        ];
    }

    /** One more photo check after the rules: the total number of pixels (a very large photo uses too much memory). */
    public function after(): array
    {
        return [function (Validator $validator) {
            $file = $this->file('photo');
            $size = $file instanceof UploadedFile && $file->isValid() ? @getimagesize($file->getRealPath()) : false;
            if ($size && $size[0] * $size[1] > CropListingPhotoService::MAX_PIXELS) {
                $validator->errors()->add('photo', __('This photo is too large in pixels. Use a photo of at most 6000 pixels on each side and 12 megapixels.'));
            }
        }];
    }

    /**
     * The farmer's answers to save. Only keys from rules(), so the owner, urgency, status and AI answer can never be
     * sent in. A missing name and an empty checklist are saved as null and [].
     *
     * @return array<string, mixed>
     */
    public function assessmentFields(): array
    {
        $fields = $this->safe()->only(['species', 'animal_label', 'age_group', 'symptoms', 'symptom_duration', 'eating', 'drinking', 'description']);

        // With "+", keys on the LEFT win: the farmer's answers first, the defaults only fill what is missing.
        return array_filter($fields, fn ($value) => $value !== null) + ['animal_label' => null, 'symptoms' => []];
    }

    public function messages(): array
    {
        $choose = __('Choose one. Choose “Not sure” if you cannot tell.');

        return [
            'species.required' => __('Choose cow or goat.'), 'species.in' => __('Choose cow or goat.'),
            'age_group.required' => $choose, 'age_group.in' => $choose,
            'symptom_duration.required' => $choose, 'symptom_duration.in' => $choose,
            'eating.required' => $choose, 'eating.in' => $choose,
            'drinking.required' => $choose, 'drinking.in' => $choose,
            'symptoms.*.in' => __('One of the chosen signs is not on the list. Please choose again.'),
            'symptoms.*.distinct' => __('One of the chosen signs is not on the list. Please choose again.'),
            'animal_label.max' => __('The name or tag is too long. Use 60 characters or fewer.'),
            'description.required' => __('Describe what you see in your animal.'),
            'description.min' => __('Describe the problem in a little more detail (at least 10 characters).'),
            'description.max' => __('Your description is too long. Use 2,000 characters or fewer.'),
            'photo.uploaded' => __('The photo did not finish uploading, probably because it is too large for the server. Choose a smaller photo (5 MB or less).'),
            'photo.file' => __('The photo could not be read. Choose it again.'),
            'photo.max' => __('The photo is larger than 5 MB. Choose a smaller photo.'),
            'photo.mimes' => __('The photo must be a JPG or PNG file.'),
            'photo.mimetypes' => __('The photo must be a JPG or PNG file.'),
            'photo.dimensions' => __('The photo is too large in pixels. Use a photo of at most 6000 pixels on each side.'),
            'submission_token.required' => __('This form has expired. Open “Check an animal” again.'),
            'submission_token.uuid' => __('This form has expired. Open “Check an animal” again.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'species' => __('animal'), 'animal_label' => __('name or tag'), 'age_group' => __('age'),
            'symptoms' => __('signs'), 'symptom_duration' => __('how long'), 'eating' => __('eating'),
            'drinking' => __('drinking'), 'description' => __('description'), 'photo' => __('photo'),
        ];
    }
}

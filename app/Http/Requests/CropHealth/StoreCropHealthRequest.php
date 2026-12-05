<?php

namespace App\Http\Requests\CropHealth;

use App\Models\CropHealthRecord;
use App\Services\CropListingPhotoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Check a crop problem" form (route guidance.crop-health.store). F16.
 *
 * Exactly one photo is required (the SRS asks for a photo of the sick crop). It follows the project's photo rule
 * (JPG or PNG, 5 MB, same as F1, F6 and F15); the file's real content is checked, not only its name.
 * The owner, status, AI answer and photo path are never read from the form.
 */
class StoreCropHealthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', CropHealthRecord::class);
    }

    public function rules(): array
    {
        $side = CropListingPhotoService::MAX_SIDE;

        return [
            'submission_token' => ['required', 'uuid'],
            'crop_name' => ['required', 'string', 'max:100'],
            'crop_stage' => ['required', Rule::in(array_keys(CropHealthRecord::CROP_STAGES))],
            'affected_part' => ['required', Rule::in(array_keys(CropHealthRecord::AFFECTED_PARTS))],
            'spread' => ['required', Rule::in(array_keys(CropHealthRecord::SPREADS))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'photo' => [
                'required', 'bail', 'file', 'max:'.CropListingPhotoService::MAX_KILOBYTES,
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
     * The farmer's input to save. Only keys from rules(), so the owner, status and AI answer can never be sent in.
     *
     * @return array<string, mixed>
     */
    public function assessmentFields(): array
    {
        return $this->safe()->only(['crop_name', 'crop_stage', 'affected_part', 'spread', 'description']);
    }

    public function messages(): array
    {
        $choose = __('Choose one. Choose “Not sure” if you cannot tell.');

        return [
            'crop_name.required' => __('Write the name of the crop.'),
            'crop_stage.required' => $choose, 'crop_stage.in' => $choose,
            'affected_part.required' => $choose, 'affected_part.in' => $choose,
            'spread.required' => $choose, 'spread.in' => $choose,
            'description.required' => __('Describe what you see on the crop.'),
            'description.min' => __('Describe the problem in a little more detail (at least 10 characters).'),
            'description.max' => __('Your description is too long. Use 2,000 characters or fewer.'),
            'photo.required' => __('Add one photo of the sick crop.'),
            'photo.uploaded' => __('The photo did not finish uploading, probably because it is too large for the server. Choose a smaller photo (5 MB or less).'),
            'photo.file' => __('The photo could not be read. Choose it again.'),
            'photo.max' => __('The photo is larger than 5 MB. Choose a smaller photo.'),
            'photo.mimes' => __('The photo must be a JPG or PNG file.'),
            'photo.mimetypes' => __('The photo must be a JPG or PNG file.'),
            'photo.dimensions' => __('The photo is too large in pixels. Use a photo of at most 6000 pixels on each side.'),
            'submission_token.required' => __('This form has expired. Open “Check a crop problem” again.'),
            'submission_token.uuid' => __('This form has expired. Open “Check a crop problem” again.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'crop_name' => __('crop name'), 'crop_stage' => __('crop stage'), 'affected_part' => __('affected part'),
            'spread' => __('spread'), 'description' => __('description'), 'photo' => __('photo'),
        ];
    }
}

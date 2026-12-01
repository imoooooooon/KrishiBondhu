<?php

namespace App\Services;

use App\Exceptions\UnusableCropPhotoException;
use App\Models\CropHealthRecord;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The business rules of crop disease identification (F16).
 *
 * createRecord(): save the farmer's input and the required photo (privately), once per submitted form.
 * Asking the AI service is added in F16 T4.
 */
class CropHealthService
{
    public function __construct(private readonly CropListingPhotoService $photos) {}

    /**
     * Save a new assessment. Returns [record, created]: created is false when this farmer already sent the same
     * form (double click, reload, two requests at once). Then the existing record is returned unchanged and any
     * photo saved by THIS call is deleted.
     *
     * @param  array<string, mixed>  $fields  crop_name, crop_stage, affected_part, spread, description
     * @return array{0: CropHealthRecord, 1: bool}
     */
    public function createRecord(User $farmer, array $fields, string $submissionToken, UploadedFile $photo, string $locale): array
    {
        if ($existing = $this->findBySubmission($farmer, $submissionToken)) {
            return [$existing, false]; // the common case: no new photo is even stored
        }

        $photoPath = $this->storePhoto($photo);

        try {
            $record = new CropHealthRecord($fields);
            $record->farmer_id = $farmer->id; // always the signed-in account, never a form field
            $record->submission_token = $submissionToken;
            $record->photo_path = $photoPath;
            $record->locale = $locale === 'bn' ? 'bn' : 'en';
            $record->save();
        } catch (UniqueConstraintViolationException $e) {
            // Two identical submissions passed the check above together; the unique index let only one row in.
            $this->photos->delete([$photoPath]); // only the file this call made
            if ($winner = $this->findBySubmission($farmer, $submissionToken)) {
                return [$winner, false];
            }

            throw $e; // a different unique rule failed: a real error, not a duplicate
        } catch (Throwable $e) {
            $this->photos->delete([$photoPath]); // no record, so do not leave its photo behind

            throw $e;
        }

        return [$record, true];
    }

    /**
     * Save the photo with the project's photo service: it proves the file is a real JPG/PNG, resizes it to at most
     * 1600 px, removes metadata (such as the farm's GPS position) and gives it a random name on the private disk.
     * F16 shows one size only, so the thumbnail it also makes is deleted straight away.
     */
    private function storePhoto(UploadedFile $photo): string
    {
        try {
            $stored = $this->photos->store($photo, CropHealthRecord::PHOTO_DIRECTORY);
        } catch (UnusableCropPhotoException $e) {
            throw ValidationException::withMessages(['photo' => $e->userMessage()]);
        }

        $this->photos->delete([$stored['thumbnail_path']]);

        return $stored['display_path'];
    }

    private function findBySubmission(User $farmer, string $submissionToken): ?CropHealthRecord
    {
        return CropHealthRecord::query()
            ->where('farmer_id', $farmer->id)
            ->where('submission_token', $submissionToken)
            ->first();
    }
}

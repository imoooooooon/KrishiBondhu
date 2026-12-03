<?php

namespace App\Services;

use App\Exceptions\UnusableCropPhotoException;
use App\Models\AnimalHealthRecord;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * The business rules of animal health guidance (F17).
 *
 * createRecord(): save the farmer's answers, the urgency worked out by the application's rules, and the optional photo
 * (privately), once per submitted form. The urgency rules and asking the AI service are added in F17 T4; this service
 * never decides the urgency itself, it only refuses to save an assessment without a valid one.
 */
class AnimalHealthService
{
    /** Laravel's name for the unique index on (farmer_id, submission_token) in the F17 migration. */
    private const SUBMISSION_INDEX = 'animal_health_records_farmer_id_submission_token_unique';

    public function __construct(private readonly CropListingPhotoService $photos) {}

    /**
     * Save a new assessment. Returns [record, created]: created is false when this farmer already sent the same form
     * (double click, reload, two requests at once). Then the existing assessment is returned unchanged and any photo
     * saved by THIS call is deleted.
     *
     * @param  array<string, mixed>  $fields  the farmer's answers (StoreAnimalHealthRequest::assessmentFields())
     * @param  list<string>  $urgencyReasons
     * @return array{0: AnimalHealthRecord, 1: bool}
     *
     * @throws InvalidArgumentException when the urgency is not a known level (a bug in the caller, never the farmer's fault)
     */
    public function createRecord(User $farmer, array $fields, string $submissionToken, ?UploadedFile $photo, string $locale, string $urgency, array $urgencyReasons): array
    {
        // Checked before anything is stored: no assessment may be saved without a real urgency level.
        if (! in_array($urgency, AnimalHealthRecord::URGENCIES, true)) {
            throw new InvalidArgumentException('Unknown urgency level.');
        }

        if ($existing = $this->findBySubmission($farmer, $submissionToken)) {
            return [$existing, false]; // the common case: no new photo is even stored
        }

        $photoPath = $photo ? $this->storePhoto($photo) : null;

        try {
            $record = new AnimalHealthRecord($fields);
            $record->farmer_id = $farmer->id; // always the signed-in account, never a form field
            $record->submission_token = $submissionToken;
            $record->photo_path = $photoPath;
            $record->locale = $locale === 'bn' ? 'bn' : 'en';
            $record->urgency = $urgency;
            $record->urgency_reasons = array_values($urgencyReasons);
            $record->save();
        } catch (UniqueConstraintViolationException $e) {
            $this->deletePhoto($photoPath); // only the file this call made

            // Only a clash on the (farmer, form token) index means "two identical submissions passed the check above
            // together". Any other unique rule failing is a real error and must not be hidden as a duplicate.
            if (str_contains($e->getMessage(), self::SUBMISSION_INDEX) && ($winner = $this->findBySubmission($farmer, $submissionToken))) {
                return [$winner, false];
            }

            throw $e;
        } catch (Throwable $e) {
            $this->deletePhoto($photoPath); // no record, so do not leave its photo behind

            throw $e;
        }

        return [$record, true];
    }

    /**
     * Save the photo with the project's photo service: it proves the file is a real JPG/PNG, resizes it to at most
     * 1600 px, removes metadata (such as the farm's GPS position) and gives it a random name on the private disk.
     * F17 shows one size only, so the thumbnail it also makes is deleted straight away.
     */
    private function storePhoto(UploadedFile $photo): string
    {
        try {
            $stored = $this->photos->store($photo, AnimalHealthRecord::PHOTO_DIRECTORY);
        } catch (UnusableCropPhotoException $e) {
            throw ValidationException::withMessages(['photo' => $e->userMessage()]);
        }

        $this->photos->delete([$stored['thumbnail_path']]);

        return $stored['display_path'];
    }

    private function deletePhoto(?string $path): void
    {
        if ($path !== null) {
            $this->photos->delete([$path]);
        }
    }

    private function findBySubmission(User $farmer, string $submissionToken): ?AnimalHealthRecord
    {
        return AnimalHealthRecord::query()
            ->where('farmer_id', $farmer->id)
            ->where('submission_token', $submissionToken)
            ->first();
    }
}

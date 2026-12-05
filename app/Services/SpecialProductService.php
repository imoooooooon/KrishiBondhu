<?php

namespace App\Services;

use App\Exceptions\SpecialProductConflictException;
use App\Exceptions\UnusableCropPhotoException;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Every write to a special product (issue #71, an addition to F11). Follows F25's AgriculturalProductService:
 *  1. The photo is decoded and stored BEFORE the transaction, so the row is locked only briefly.
 *  2. Changes lock the row and compare the version the contributor's page was opened with: a change from an old tab
 *     is refused with a 409, never applied.
 *  3. If anything fails, the NEW photo files of this attempt are deleted; an OLD photo is deleted only after commit.
 *  4. The same form sent twice (submission_token) records one special product.
 */
class SpecialProductService
{
    public function __construct(private readonly CropListingPhotoService $photos) {}

    /**
     * @param  array<string, mixed>  $fields  validated SpecialProduct fields
     * @return array{0: SpecialProduct, 1: bool} the special product, and whether THIS request created it
     */
    public function record(User $contributor, array $fields, string $submissionToken, ?UploadedFile $photo = null): array
    {
        $existing = $this->findBySubmission($contributor, $submissionToken);
        if ($existing) {
            return [$existing, false];
        }

        $stored = $this->storePhoto($photo);

        try {
            $special = new SpecialProduct($fields);
            $special->contributor_id = $contributor->id;
            $special->submission_token = $submissionToken;
            $special->version = 1;
            $this->applyPhoto($special, $stored);
            $special->save();
        } catch (UniqueConstraintViolationException $e) {
            // Two identical submissions raced past the check above; the database let only one win.
            $this->photos->delete($this->pathsOf($stored));
            $winner = $this->findBySubmission($contributor, $submissionToken);
            if ($winner) {
                return [$winner, false];
            }

            throw $e;
        } catch (Throwable $e) {
            $this->photos->delete($this->pathsOf($stored));

            throw $e;
        }

        return [$special, true];
    }

    /**
     * Correct the text, price, unit or photo. A new photo replaces the old one; $removePhoto removes it.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $submittedText  shown back if the page was out of date
     */
    public function correct(SpecialProduct $special, int $version, array $fields, ?UploadedFile $photo = null, bool $removePhoto = false, array $submittedText = []): SpecialProduct
    {
        $stored = $this->storePhoto($photo);

        try {
            [$special, $oldPaths] = DB::transaction(function () use ($special, $version, $fields, $stored, $removePhoto, $submittedText) {
                $locked = $this->lockCurrent($special, $version, $submittedText);
                $oldPaths = ($stored !== null || $removePhoto) ? $locked->photoPaths() : [];

                $locked->fill($fields);
                if ($stored !== null) {
                    $this->applyPhoto($locked, $stored);
                } elseif ($removePhoto) {
                    $this->clearPhoto($locked);
                }

                if (! $locked->isDirty()) {
                    throw ValidationException::withMessages(['title' => __('Nothing changed. Change something, or cancel.')]);
                }

                $locked->version = $locked->version + 1;
                $locked->save();

                return [$locked, $oldPaths];
            });
        } catch (Throwable $e) {
            $this->photos->delete($this->pathsOf($stored));

            throw $e;
        }

        $this->photos->delete($oldPaths); // after commit: a failure here only leaves a private orphan file

        return $special;
    }

    /** Withdraw: hidden everywhere, kept in the database with the reason (and its photo files, like F11 and F25). */
    public function withdraw(SpecialProduct $special, int $version, string $reason): void
    {
        DB::transaction(function () use ($special, $version, $reason) {
            $locked = $this->lockCurrent($special, $version);
            $locked->withdrawal_reason = $reason;
            $locked->version = $locked->version + 1;
            $locked->deleted_at = $locked->freshTimestamp();
            $locked->save();
        });
    }

    /** Lock the row until the transaction ends. Withdrawn meanwhile: 404; changed meanwhile: 409. */
    private function lockCurrent(SpecialProduct $special, int $version, array $submittedText = []): SpecialProduct
    {
        $locked = SpecialProduct::query()->whereKey($special->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->version !== $version) {
            throw new SpecialProductConflictException($locked, $submittedText);
        }

        return $locked;
    }

    /** @return array{display_path: string, thumbnail_path: string, display_width: int, display_height: int}|null */
    private function storePhoto(?UploadedFile $photo): ?array
    {
        if ($photo === null) {
            return null;
        }

        try {
            return $this->photos->store($photo, SpecialProduct::PHOTO_DIRECTORY);
        } catch (UnusableCropPhotoException $e) {
            throw ValidationException::withMessages(['photo' => $e->userMessage()]);
        }
    }

    private function applyPhoto(SpecialProduct $special, ?array $stored): void
    {
        if ($stored === null) {
            return;
        }

        $special->photo_path = $stored['display_path'];
        $special->photo_thumbnail_path = $stored['thumbnail_path'];
        $special->photo_width = $stored['display_width'];
        $special->photo_height = $stored['display_height'];
    }

    private function clearPhoto(SpecialProduct $special): void
    {
        $special->photo_path = null;
        $special->photo_thumbnail_path = null;
        $special->photo_width = null;
        $special->photo_height = null;
    }

    /** @return list<string> */
    private function pathsOf(?array $stored): array
    {
        return $stored === null ? [] : [$stored['display_path'], $stored['thumbnail_path']];
    }

    private function findBySubmission(User $contributor, string $submissionToken): ?SpecialProduct
    {
        return SpecialProduct::withTrashed()
            ->where('contributor_id', $contributor->id)
            ->where('submission_token', $submissionToken)
            ->first();
    }
}

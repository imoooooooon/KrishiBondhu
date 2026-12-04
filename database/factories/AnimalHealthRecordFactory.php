<?php

namespace Database\Factories;

use App\Exceptions\AiGuidanceException;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Test animal health assessments (F17). Default: a new, pending assessment of an adult cow without a photo.
 *
 * The urgency here is a TEST value set explicitly; the real one is worked out by the application's rules (F17 T4).
 * The symptom codes are placeholders until the approved symptom list exists.
 *
 * Example: AnimalHealthRecord::factory()->for($farmer, 'farmer')->failed()->create();
 *
 * @extends Factory<AnimalHealthRecord>
 */
class AnimalHealthRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'farmer_id' => User::factory()->withRoles(Role::FARMER),
            'submission_token' => (string) Str::uuid(),
            'species' => 'cow',
            'animal_label' => null,
            'age_group' => 'adult',
            'symptoms' => ['test_symptom'],
            'symptom_duration' => '1_3_days',
            'eating' => 'less',
            'drinking' => 'normal',
            'description' => 'Eating less than usual since yesterday and standing apart from the herd.',
            'photo_path' => null,
            'locale' => 'en',
            'urgency' => AnimalHealthRecord::URGENCY_VET_NEEDED,
            'urgency_reasons' => ['test_reason'],
            'status' => AnimalHealthRecord::STATUS_PENDING,
            'attempt_count' => 0,
        ];
    }

    /** An answered request. The guidance structure is defined by the F17 service (T4). */
    public function completed(array $guidance = []): static
    {
        return $this->state([
            'status' => AnimalHealthRecord::STATUS_COMPLETED,
            'attempt_count' => 1,
            'last_attempt_at' => now(),
            'completed_at' => now(),
            'ai_model' => 'test-model',
            // A small, valid answer in AnimalHealthService's structure (or the given changes on top of it).
            'guidance' => array_merge([
                'photo_assessment' => 'no_photo',
                'summary' => 'Your adult cow has loose dung and is eating less since yesterday.',
                'possible_causes' => [['name' => 'Digestive upset', 'matching_signs' => 'Loose dung and eating less fit this.']],
                'safe_care' => ['Keep clean drinking water within reach.'],
                'warning_signs' => ['The cow stops drinking or cannot stand.'],
                'limitations' => ['This is not a diagnosis; a veterinarian must examine the animal.'],
                'urgent_vet_advised' => false,
            ], $guidance),
        ]);
    }

    /** A request whose last attempt failed some time ago (the retry cooldown has passed). */
    public function failed(string $errorCode = AiGuidanceException::TIMEOUT, int $attempts = 1): static
    {
        return $this->state([
            'status' => AnimalHealthRecord::STATUS_FAILED,
            'attempt_count' => $attempts,
            'last_attempt_at' => now()->subMinutes(10),
            'error_code' => $errorCode,
        ]);
    }

    /** With a real (tiny) JPEG at photo_path on the private disk. Call Storage::fake('local') first in tests. */
    public function withPhoto(): static
    {
        return $this->afterCreating(function (AnimalHealthRecord $record) {
            $record->forceFill(['photo_path' => $record->photo_path ?? AnimalHealthRecord::PHOTO_DIRECTORY.'/factory-'.Str::random(24).'-display.jpg'])->save();
            $image = imagecreatetruecolor(16, 10);
            ob_start();
            imagejpeg($image);
            Storage::disk('local')->put($record->photo_path, ob_get_clean());
        });
    }

    /** An emergency: saved as "skipped", never sent to the AI. */
    public function skipped(): static
    {
        return $this->state([
            'status' => AnimalHealthRecord::STATUS_SKIPPED,
            'urgency' => AnimalHealthRecord::URGENCY_EMERGENCY,
            'urgency_reasons' => ['cannot_stand'],
        ]);
    }

    /** A request that another web request is working on right now. */
    public function processing(): static
    {
        return $this->state([
            'status' => AnimalHealthRecord::STATUS_PROCESSING,
            'attempt_count' => 1,
            'last_attempt_at' => now(),
        ]);
    }
}

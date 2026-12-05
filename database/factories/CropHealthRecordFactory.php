<?php

namespace Database\Factories;

use App\Exceptions\AiGuidanceException;
use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Test crop disease identification requests (F16). Default: a new, pending request.
 * photo_path is only a name; no file is written unless withPhoto() is used.
 *
 * Example: CropHealthRecord::factory()->for($farmer, 'farmer')->failed()->create();
 *
 * @extends Factory<CropHealthRecord>
 */
class CropHealthRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'farmer_id' => User::factory()->withRoles(Role::FARMER),
            'submission_token' => (string) Str::uuid(),
            'crop_name' => fake()->randomElement(['Boro rice', 'Potato', 'Tomato', 'Brinjal', 'Jute']),
            'crop_stage' => 'vegetative',
            'affected_part' => 'leaf',
            'spread' => 'patches',
            'description' => 'Brown spots with yellow edges on the lower leaves.',
            'photo_path' => CropHealthRecord::PHOTO_DIRECTORY.'/factory-'.Str::random(24).'-display.jpg',
            'locale' => 'en',
            'status' => CropHealthRecord::STATUS_PENDING,
            'attempt_count' => 0,
        ];
    }

    /** An answered request with a small, valid result in CropHealthService's structure (or the given changes). */
    public function completed(array $guidance = []): static
    {
        return $this->state([
            'status' => CropHealthRecord::STATUS_COMPLETED,
            'attempt_count' => 1,
            'last_attempt_at' => now(),
            'completed_at' => now(),
            'ai_model' => 'test-model',
            'guidance' => array_merge([
                'photo_quality' => 'clear',
                'observed_symptoms' => ['Brown spots with yellow edges on lower leaves.'],
                'possible_problems' => [[
                    'name' => 'Early blight', 'kind' => 'disease',
                    'matching_signs' => 'Brown spots with rings fit this disease.',
                    'how_to_check' => 'Look for rings inside the spots on the oldest leaves.',
                ]],
                'care_steps' => ['Remove badly affected lower leaves.'],
                'prevention' => ['Do not water the leaves in the evening.'],
                'limitations' => ['This is not a confirmed diagnosis.'],
                'see_expert_when' => ['Spots spread to most plants within a few days.'],
            ], $guidance),
        ]);
    }

    /** A request whose last attempt failed some time ago (the retry cooldown has passed). */
    public function failed(string $errorCode = AiGuidanceException::TIMEOUT, int $attempts = 1): static
    {
        return $this->state([
            'status' => CropHealthRecord::STATUS_FAILED,
            'attempt_count' => $attempts,
            'last_attempt_at' => now()->subMinutes(10),
            'error_code' => $errorCode,
        ]);
    }

    /** With a real (tiny) JPEG at photo_path on the private disk. Call Storage::fake('local') first in tests. */
    public function withPhoto(): static
    {
        return $this->afterCreating(function (CropHealthRecord $record) {
            $image = imagecreatetruecolor(16, 10);
            ob_start();
            imagejpeg($image);
            Storage::disk('local')->put($record->photo_path, ob_get_clean());
        });
    }

    /** A request that another web request is working on right now. */
    public function processing(): static
    {
        return $this->state([
            'status' => CropHealthRecord::STATUS_PROCESSING,
            'attempt_count' => 1,
            'last_attempt_at' => now(),
        ]);
    }
}

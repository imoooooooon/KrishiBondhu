<?php

namespace Database\Factories;

use App\Exceptions\AiGuidanceException;
use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test crop disease identification requests (F16). Default: a new, pending request.
 * photo_path is only a name; no file is written (tests that read the photo store one themselves).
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

    /** An answered request. The guidance shape is defined by CropHealthService (F16 T4). */
    public function completed(array $guidance = ['limitations' => ['This is preliminary guidance, not a confirmed diagnosis.']]): static
    {
        return $this->state([
            'status' => CropHealthRecord::STATUS_COMPLETED,
            'attempt_count' => 1,
            'last_attempt_at' => now(),
            'completed_at' => now(),
            'ai_model' => 'test-model',
            'guidance' => $guidance,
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

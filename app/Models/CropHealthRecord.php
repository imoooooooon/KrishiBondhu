<?php

namespace App\Models;

use App\Exceptions\AiGuidanceException;
use Database\Factories\CropHealthRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One crop disease identification request from a farmer and the AI's preliminary guidance (F16).
 *
 * Status:  pending -> processing -> completed
 *                                -> failed -> processing (retry) -> completed or failed
 *
 * The rules about WHEN a request may be (re)tried live here: claimAttempt(), finishAttempt(), canRetry().
 * WHO may do it is decided by CropHealthRecordPolicy.
 */
class CropHealthRecord extends Model
{
    /** @use HasFactory<CropHealthRecordFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /** Form choices: saved code => English label (also the lang/bn.json key and what the AI is told). */
    public const CROP_STAGES = [
        'seedling' => 'Seedling', 'vegetative' => 'Growing leaves and stems', 'flowering' => 'Flowering',
        'fruiting' => 'Fruit or grain forming', 'harvest' => 'Near harvest', 'not_sure' => 'Not sure',
    ];

    public const AFFECTED_PARTS = [
        'leaf' => 'Leaves', 'stem' => 'Stem', 'root' => 'Roots', 'fruit_or_grain' => 'Fruit or grain',
        'whole_plant' => 'Whole plant', 'not_sure' => 'Not sure',
    ];

    public const SPREADS = [
        'few_plants' => 'A few plants', 'patches' => 'Patches in the field', 'most_of_field' => 'Most of the field',
        'not_sure' => 'Not sure',
    ];

    public const PHOTO_DIRECTORY = 'crop-health-photos';

    public const PER_PAGE = 10;

    /** Dates are shown in Bangladesh time. */
    public const TIMEZONE = 'Asia/Dhaka';

    // shortcut: fixed limits instead of a config file, because nobody needs to change them per server yet; move to config/ if that changes.
    public const MAX_ATTEMPTS = 3;

    public const RETRY_COOLDOWN_SECONDS = 30;

    /** Must stay longer than GeminiClient's whole-request timeout (services.gemini.timeout, 20 s); a test checks this. */
    public const STALE_AFTER_SECONDS = 120;

    /** Only what the farmer types or chooses. Owner, status, AI answer and attempt counters can never come from a form. */
    protected $fillable = ['crop_name', 'crop_stage', 'affected_part', 'spread', 'description'];

    /** A new request starts as pending with no attempts (same as the database defaults). */
    protected $attributes = ['status' => self::STATUS_PENDING, 'attempt_count' => 0];

    protected function casts(): array
    {
        return [
            'guidance' => 'array',
            'attempt_count' => 'integer',
            'last_attempt_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    /**
     * Requests that may start an attempt RIGHT NOW, with attempts left:
     *  - pending (never tried),
     *  - failed, once the retry cooldown has passed,
     *  - stuck in "processing" (started before the stale threshold, or with no start time at all).
     * claimAttempt() uses this inside ONE update statement, so no request can skip these rules.
     */
    public function scopeClaimable(Builder $query): void
    {
        $startedBefore = fn (Carbon $moment) => fn (Builder $q) => $q
            ->whereNull('last_attempt_at')->orWhere('last_attempt_at', '<=', $moment);

        $query->where('attempt_count', '<', self::MAX_ATTEMPTS)
            ->where(function (Builder $state) use ($startedBefore) {
                $state->where('status', self::STATUS_PENDING)
                    ->orWhere(fn (Builder $failed) => $failed
                        ->where('status', self::STATUS_FAILED)
                        ->where($startedBefore(now()->subSeconds(self::RETRY_COOLDOWN_SECONDS))))
                    ->orWhere(fn (Builder $stuck) => $stuck
                        ->where('status', self::STATUS_PROCESSING)
                        ->where($startedBefore(self::staleBefore())));
            });
    }

    /**
     * Start one attempt and return its number, or null when the record may not be claimed now.
     *
     * Compare-and-set in ONE update: it only matches while attempt_count still has the value we read, so the number
     * we return is exactly the one this update wrote. When two requests race, only one gets a number.
     */
    public function claimAttempt(): ?int
    {
        $current = self::query()->whereKey($this->id)->value('attempt_count');
        if ($current === null) {
            return null;
        }

        $attempt = $current + 1;
        $claimed = self::query()->whereKey($this->id)->where('attempt_count', $current)->claimable()->update([
            'status' => self::STATUS_PROCESSING,
            'attempt_count' => $attempt,
            'last_attempt_at' => now(),
            'error_code' => null,
        ]);

        $this->refresh();

        return $claimed === 1 ? $attempt : null;
    }

    /**
     * Save the result of attempt number $attempt (the value claimAttempt() returned). Changes nothing and returns
     * false if that attempt is no longer the running one, so a very late answer cannot overwrite a newer result.
     *
     * @param  array<string, mixed>  $changes
     */
    public function finishAttempt(int $attempt, array $changes): bool
    {
        $saved = self::query()
            ->whereKey($this->id)
            ->where('status', self::STATUS_PROCESSING)
            ->where('attempt_count', $attempt)
            ->update($changes);

        $this->refresh();

        return $saved === 1;
    }

    /** A "processing" request whose attempt started before this moment has got stuck (for example the server stopped). */
    public static function staleBefore(): Carbon
    {
        return now()->subSeconds(self::STALE_AFTER_SECONDS);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isStuck(): bool
    {
        return $this->status === self::STATUS_PROCESSING
            && ($this->last_attempt_at === null || $this->last_attempt_at->lte(self::staleBefore()));
    }

    /** An attempt is running right now. */
    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_PROCESSING && ! $this->isStuck();
    }

    public function attemptsLeft(): int
    {
        return max(0, self::MAX_ATTEMPTS - $this->attempt_count);
    }

    /**
     * Is this request eligible for another attempt at all (shows "Try again")? It may still have to wait:
     * canRetry() && retryWaitSeconds() === 0 is exactly when scopeClaimable() matches it.
     */
    public function canRetry(): bool
    {
        $waiting = $this->status === self::STATUS_PENDING || $this->isFailed() || $this->isStuck();

        return $waiting && $this->attemptsLeft() > 0;
    }

    /** Seconds the farmer still has to wait before the next try (0 = can try now). */
    public function retryWaitSeconds(): int
    {
        if ($this->last_attempt_at === null) {
            return 0;
        }

        $readyAt = $this->last_attempt_at->copy()->addSeconds(self::RETRY_COOLDOWN_SECONDS);

        return now()->lt($readyAt) ? (int) ceil(now()->diffInSeconds($readyAt, true)) : 0;
    }

    /** @return array<string, string> code => label in the page language, for the form */
    public static function cropStageLabels(): array
    {
        return array_map(fn (string $label) => __($label), self::CROP_STAGES);
    }

    /** @return array<string, string> */
    public static function affectedPartLabels(): array
    {
        return array_map(fn (string $label) => __($label), self::AFFECTED_PARTS);
    }

    /** @return array<string, string> */
    public static function spreadLabels(): array
    {
        return array_map(fn (string $label) => __($label), self::SPREADS);
    }

    public function cropStageLabel(): string
    {
        return __(self::CROP_STAGES[$this->crop_stage] ?? 'Not sure');
    }

    public function affectedPartLabel(): string
    {
        return __(self::AFFECTED_PARTS[$this->affected_part] ?? 'Not sure');
    }

    public function spreadLabel(): string
    {
        return __(self::SPREADS[$this->spread] ?? 'Not sure');
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isCompleted() => __('Ready'),
            $this->isFailed(), $this->isStuck() => __('Failed'),
            $this->isInProgress() => __('In progress'),
            default => __('Waiting'),
        };
    }

    /** Badge colour for the status (design system tones). */
    public function statusTone(): string
    {
        return match (true) {
            $this->isCompleted() => 'success',
            $this->isFailed(), $this->isStuck() => 'danger',
            default => 'info',
        };
    }

    /**
     * A simple message about why the last attempt failed, built from our own safe error code.
     * The provider's raw error text is never shown. Same wording as F15 where the meaning is the same.
     */
    public function failureMessage(): string
    {
        if ($this->isStuck()) {
            return __('The last attempt did not finish. Your observations have been saved. Please try again.');
        }

        return match ($this->error_code) {
            AiGuidanceException::NOT_CONFIGURED,
            AiGuidanceException::INVALID_CREDENTIALS,
            AiGuidanceException::ACCESS_DENIED,
            AiGuidanceException::MODEL_UNAVAILABLE => __('The AI guidance service is not set up correctly on this website yet. Your observations have been saved. Please try again later.'),
            AiGuidanceException::RATE_LIMITED => __('The AI service is very busy right now. Your observations have been saved. Please try again in a few minutes.'),
            AiGuidanceException::PROVIDER_REJECTED => __('The AI service could not give guidance for this request. Your observations have been saved. You can try again, or make a new request with a clearer description.'),
            AiGuidanceException::INVALID_RESPONSE => __('The AI service gave an answer we could not use. Your observations have been saved. Please try again.'),
            AiGuidanceException::PHOTO_MISSING => __('The saved photo could not be read. Please make a new request and choose the photo again.'),
            default => __('We could not generate guidance right now. Your observations have been saved. Please try again later.'),
        };
    }

    /** The photo is private: this URL goes through CropHealthController@photo, which checks the owner. */
    public function photoUrl(): string
    {
        return route('guidance.crop-health.photo', $this);
    }

    /**
     * One list of text items from the saved guidance, e.g. guidanceList('care_steps'). Always a list of strings,
     * so the result page never breaks on a missing or damaged list.
     *
     * @return list<string>
     */
    public function guidanceList(string $key): array
    {
        $items = $this->guidance[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, 'is_string')) : [];
    }

    /**
     * The saved possible problems, keeping only complete ones (each value a string).
     *
     * @return list<array{name: string, kind: string, matching_signs: string, how_to_check: string}>
     */
    public function possibleProblems(): array
    {
        $problems = $this->guidance['possible_problems'] ?? [];
        $fields = ['name', 'kind', 'matching_signs', 'how_to_check'];

        return is_array($problems) ? array_values(array_filter($problems, fn ($problem) => is_array($problem)
            && count(array_filter(array_intersect_key($problem, array_flip($fields)), 'is_string')) === count($fields))) : [];
    }

    /** Was the photo clear enough for the AI to name possible problems? Anything unknown counts as not clear. */
    public function photoWasClear(): bool
    {
        return ($this->guidance['photo_quality'] ?? null) === 'clear';
    }

    public static function problemKindLabel(string $kind): string
    {
        return __(match ($kind) {
            'disease' => 'Disease',
            'pest' => 'Pest',
            'nutrient' => 'Nutrient problem',
            'water_or_weather' => 'Water or weather',
            default => 'Other',
        });
    }

    /**
     * The three F19 treatment-form fields this check can fill in: the farmer's OWN words only. No AI suggestion is
     * copied, and what was actually done (notes, dates, status) is always typed by the farmer.
     * F16's limits (crop 100, description 2000) already fit F19's (subject 120, problem 2000), so nothing is cut.
     *
     * @return array{category: string, subject_name: string, problem: string}
     */
    public function treatmentDraft(): array
    {
        return [
            'category' => TreatmentRecord::CATEGORY_CROP,
            'subject_name' => $this->crop_name,
            'problem' => $this->description,
        ];
    }

    /** Request date and time in Bangladesh time, in the page language. */
    public function requestedAtForDisplay(): string
    {
        return $this->created_at->timezone(self::TIMEZONE)->translatedFormat('j M Y, g:i a');
    }
}

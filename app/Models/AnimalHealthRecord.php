<?php

namespace App\Models;

use App\Exceptions\AiGuidanceException;
use Database\Factories\AnimalHealthRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * One animal health assessment of a cow or goat and the AI's preliminary guidance (F17).
 *
 * Status:  pending -> processing -> completed
 *                                -> failed -> processing (retry) -> completed or failed
 *
 * The urgency is decided by the application's own rules before the record is saved, and the AI can never change it
 * (finishAttempt() only writes the AI result fields). WHEN a request may be (re)tried lives here; WHO may do it is
 * decided by the F17 policy.
 */
class AnimalHealthRecord extends Model
{
    /** @use HasFactory<AnimalHealthRecordFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /**
     * Emergency assessments are saved in this state and never sent to the AI: the farmer must contact a veterinarian
     * now, not wait for guidance. It is final: never claimed, never retried, and not an AI failure.
     */
    public const STATUS_SKIPPED = 'skipped';

    /** F18's vet directory filter for each species (VetDirectoryController accepts cattle | goats). */
    public const VET_FILTERS = ['cow' => 'cattle', 'goat' => 'goats'];

    public const URGENCY_EMERGENCY = 'emergency';

    public const URGENCY_VET_NEEDED = 'vet_needed';

    public const URGENCY_MONITOR = 'monitor';

    public const URGENCIES = [self::URGENCY_EMERGENCY, self::URGENCY_VET_NEEDED, self::URGENCY_MONITOR];

    /**
     * The approved symptom checklist (F17 T4): saved code => English label. Ticking a sign means "the farmer reports
     * it"; NOT ticking it means "not reported", never "absent". Which signs lead to which urgency, and the sources, are
     * in AnimalHealthUrgencyService. Context only, with no rule of their own: dull, lame, drooling, wound, coughing, nasal_discharge.
     *
     * @var array<string, string>
     */
    public const SYMPTOMS = [
        'breathing_hard' => 'Breathing very hard, mouth open or tongue out',
        'cannot_stand' => 'Cannot stand up',
        'belly_swollen_suddenly' => 'Belly suddenly swollen (often on the left side)',
        'severe_weakness' => 'Severely weak',
        'dull' => 'Dull or less active than usual',
        'diarrhoea' => 'Loose or watery dung (diarrhoea)',
        'mouth_blisters' => 'Blisters or sores in the mouth, on the tongue or lips',
        'hoof_sores' => 'Blisters or sores between the hooves',
        'lame' => 'Limping or not wanting to walk',
        'drooling' => 'Drooling much more than usual',
        'bleeding' => 'Heavy bleeding that does not stop',
        'wound' => 'Visible wound',
        'coughing' => 'Coughing',
        'nasal_discharge' => 'Discharge from the nose',
    ];

    /** Form choices: saved code => English label (also the lang/bn.json key). */
    public const SPECIES = ['cow' => 'Cow', 'goat' => 'Goat'];

    public const AGE_GROUPS = ['young' => 'Young (calf or kid)', 'adult' => 'Adult', 'not_sure' => 'Not sure'];

    public const DURATIONS = [
        'today' => 'Started today', '1_3_days' => '1 to 3 days', '4_7_days' => '4 to 7 days',
        'over_week' => 'More than a week', 'not_sure' => 'Not sure',
    ];

    public const EATING = ['normal' => 'Eating normally', 'less' => 'Eating less than usual', 'not_eating' => 'Not eating', 'not_sure' => 'Not sure'];

    public const DRINKING = ['normal' => 'Drinking normally', 'less' => 'Drinking less than usual', 'not_drinking' => 'Not drinking', 'not_sure' => 'Not sure'];

    /** The AI's verdicts that mean "this photo cannot be used": none of that answer's clinical content is kept. */
    public const UNUSABLE_PHOTO_ASSESSMENTS = ['unclear', 'not_the_animal'];

    public const PHOTO_DIRECTORY = 'animal-health-photos';

    public const PER_PAGE = 10;

    /** Dates are shown in Bangladesh time. */
    public const TIMEZONE = 'Asia/Dhaka';

    // shortcut: fixed limits instead of a config file, because nobody needs to change them per server yet; move to config/ if that changes.
    public const MAX_ATTEMPTS = 3;

    public const RETRY_COOLDOWN_SECONDS = 30;

    /** Must stay longer than GeminiClient's whole-request timeout (services.gemini.timeout, 20 s); a test checks this. */
    public const STALE_AFTER_SECONDS = 120;

    /** The only fields finishAttempt() may write: the AI result. Urgency and the farmer's answers are never among them. */
    private const ATTEMPT_RESULT_FIELDS = ['status', 'guidance', 'ai_model', 'error_code', 'completed_at'];

    /**
     * Only what the farmer types or chooses. Owner, urgency, status, AI answer and attempt counters can never come
     * from a form: urgency is set by the application's rules, the rest by the lifecycle below.
     */
    protected $fillable = ['species', 'animal_label', 'age_group', 'symptoms', 'symptom_duration', 'eating', 'drinking', 'description'];

    /** A new request starts as pending with no attempts (same as the database defaults). Urgency has no default. */
    protected $attributes = ['status' => self::STATUS_PENDING, 'attempt_count' => 0];

    protected function casts(): array
    {
        return [
            'symptoms' => 'array',
            'urgency_reasons' => 'array',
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

        // An emergency is never sent to the AI, whatever its status: refused here, in the same single UPDATE.
        $query->where('urgency', '!=', self::URGENCY_EMERGENCY)
            ->where('attempt_count', '<', self::MAX_ATTEMPTS)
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
     * Save the AI result of attempt number $attempt: ONLY the value a successful claimAttempt() returned, never the
     * current attempt_count. Changes nothing and returns false if that attempt is no longer the running one (so a very
     * late answer cannot overwrite a newer result), or if $changes does not end the attempt as completed or failed.
     * Only the AI result fields are written: anything else in $changes (such as urgency) is ignored.
     *
     * @param  array<string, mixed>  $changes
     */
    public function finishAttempt(int $attempt, array $changes): bool
    {
        if (! in_array($changes['status'] ?? null, [self::STATUS_COMPLETED, self::STATUS_FAILED], true)) {
            return false; // an attempt can only end as completed or failed; anything else would leave it half-finished
        }

        $saved = self::query()
            ->whereKey($this->id)
            ->where('status', self::STATUS_PROCESSING)
            ->where('attempt_count', $attempt)
            ->update(Arr::only($changes, self::ATTEMPT_RESULT_FIELDS));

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

    /**
     * Did the AI say the photo could not be used? Then no AI content was kept (see
     * AnimalHealthService::withoutUnusablePhotoContent()) and the page shows fixed application text instead.
     */
    public function photoWasUnusable(): bool
    {
        return in_array($this->guidance['photo_assessment'] ?? null, self::UNUSABLE_PHOTO_ASSESSMENTS, true);
    }

    /** An emergency assessment for which no AI guidance was requested on purpose. */
    public function isSkipped(): bool
    {
        return $this->status === self::STATUS_SKIPPED;
    }

    public function isEmergency(): bool
    {
        return $this->urgency === self::URGENCY_EMERGENCY;
    }

    /** @return list<string> the ticked symptom labels in the page language (unknown codes are left out) */
    public function symptomLabels(): array
    {
        return array_values(array_map(fn (string $code) => __(self::SYMPTOMS[$code]), array_filter(
            (array) $this->symptoms, fn ($code) => is_string($code) && isset(self::SYMPTOMS[$code]),
        )));
    }

    /** The photo is private: this URL goes through AnimalHealthController@photo, which checks the owner. */
    public function photoUrl(): string
    {
        return route('guidance.animal-health.photo', $this);
    }

    /**
     * A simple message about why the last attempt failed, built from our own safe error code. The provider's raw error
     * text is never shown. Same wording as F15 where the meaning is the same (so its Bangla already exists).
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

    /**
     * One list of text items from the saved guidance, e.g. guidanceList('safe_care'). Always a list of strings, so the
     * result page never breaks on a missing or damaged list. Nothing is returned for an emergency or an unusable photo.
     *
     * @return list<string>
     */
    public function guidanceList(string $key): array
    {
        if (! $this->showsAiGuidance()) {
            return [];
        }

        $items = $this->guidance[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, 'is_string')) : [];
    }

    /**
     * The saved possible causes, keeping only complete ones (both values text).
     *
     * @return list<array{name: string, matching_signs: string}>
     */
    public function possibleCauses(): array
    {
        $causes = $this->showsAiGuidance() ? ($this->guidance['possible_causes'] ?? []) : [];

        return is_array($causes) ? array_values(array_filter($causes, fn ($cause) => is_array($cause)
            && is_string($cause['name'] ?? null) && is_string($cause['matching_signs'] ?? null))) : [];
    }

    /** The AI's short summary of what the farmer reported, or null when there is none to show. */
    public function guidanceSummary(): ?string
    {
        $summary = $this->showsAiGuidance() ? ($this->guidance['summary'] ?? null) : null;

        return is_string($summary) && $summary !== '' ? $summary : null;
    }

    /**
     * May the page show AI-written guidance for this record? The single gate for every piece of AI text: never for an
     * emergency (it is never sent), never while the answer is missing, and never when the photo was unusable (that
     * answer's content was dropped when it was saved).
     */
    public function showsAiGuidance(): bool
    {
        return $this->isCompleted() && ! $this->isEmergency() && ! $this->photoWasUnusable();
    }

    /**
     * Starting values for the F19 treatment form: only what the farmer told us. No AI text is ever copied into the
     * treatment history; the farmer writes the treatment notes, dates and status themselves.
     *
     * @return array{category: string, subject_name: string, problem: string}
     */
    public function treatmentDraft(): array
    {
        return [
            'category' => TreatmentRecord::CATEGORY_ANIMAL,
            'subject_name' => $this->displayName(),
            'problem' => $this->description,
        ];
    }

    /** The F18 vet directory, filtered to vets who treat this species. */
    public function vetDirectoryUrl(): string
    {
        return route('vets.index', ['animal' => self::VET_FILTERS[$this->species] ?? null]);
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

        return $waiting && ! $this->isEmergency() && $this->attemptsLeft() > 0;
    }

    /**
     * Why a retry is refused right now, in the page language, or null when it may go ahead. One place for the wording,
     * so the retry route and the page say the same thing. Order matters: emergencies first, never an AI retry for them.
     */
    public function retryRefusal(): ?string
    {
        return match (true) {
            $this->isEmergency() => __('Emergency checks are not sent to the AI. Contact a veterinarian now.'),
            $this->isCompleted() => __('This check already has its guidance.'),
            $this->isInProgress() => __('Guidance for this check is being prepared. Please wait.'),
            $this->attemptsLeft() === 0 => __('No more tries are left for this request. You can make a new request.'),
            ! $this->canRetry() => __('This request cannot be tried again. Make a new request instead.'),
            ($wait = $this->retryWaitSeconds()) > 0 => trans_choice('Please wait :count second before trying again.|Please wait :count seconds before trying again.', $wait, ['count' => $wait]),
            default => null,
        };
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

    /**
     * code => label in the page language, for a form select, e.g. choiceLabels(self::EATING).
     *
     * @param  array<string, string>  $choices
     * @return array<string, string>
     */
    public static function choiceLabels(array $choices): array
    {
        return array_map(fn (string $label) => __($label), $choices);
    }

    public function speciesLabel(): string
    {
        return __(self::SPECIES[$this->species] ?? 'Not sure');
    }

    public function ageGroupLabel(): string
    {
        return __(self::AGE_GROUPS[$this->age_group] ?? 'Not sure');
    }

    public function durationLabel(): string
    {
        return __(self::DURATIONS[$this->symptom_duration] ?? 'Not sure');
    }

    public function eatingLabel(): string
    {
        return __(self::EATING[$this->eating] ?? 'Not sure');
    }

    public function drinkingLabel(): string
    {
        return __(self::DRINKING[$this->drinking] ?? 'Not sure');
    }

    /** What the farmer called the animal, or the species, e.g. "Lali" or "Goat". */
    public function displayName(): string
    {
        return $this->animal_label ?? $this->speciesLabel();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isSkipped() => __('Contact a vet now'),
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
            $this->isSkipped() => 'danger',
            $this->isCompleted() => 'success',
            $this->isFailed(), $this->isStuck() => 'danger',
            default => 'info',
        };
    }

    /** Request date and time in Bangladesh time, in the page language. */
    public function requestedAtForDisplay(): string
    {
        return $this->created_at->timezone(self::TIMEZONE)->translatedFormat('j M Y, g:i a');
    }
}

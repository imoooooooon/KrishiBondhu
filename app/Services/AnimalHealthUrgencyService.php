<?php

namespace App\Services;

use App\Models\AnimalHealthRecord;

/**
 * The deterministic urgency rules of F17 (approved decision table, 2026-12-04). No AI, no free text, no photo:
 * only the ticked signs and the age group. NOT clinically validated: a conservative referral aid, never a diagnosis.
 *
 * Levels: emergency (contact a vet now; no AI guidance is requested) > vet_needed (the default). "monitor" is not used:
 * no source supports a low-risk outcome, so NO combination of answers can produce "safe", and an empty checklist or
 * "not sure" answers still lead to vet_needed.
 *
 * Sources (read 2026-12-04; [NCDC] read 2026-12-04 from the PDF text):
 *  [M-BLOAT] Merck Veterinary Manual, Bloat in Ruminants — rumen "obviously distended suddenly", left flank may
 *            protrude; "Dyspnea… mouth breathing, protrusion of the tongue, extension of the head"; "will collapse and die";
 *            death "more common ~3–4 hours after onset of clinical signs".
 *  [NGT]     Veterinary Handbook (NGT), Bloat — left flank distension, respiratory distress; "immediately report to the
 *            veterinarian… if any animal appears unable to stand".
 *  [M-DIAR]  Merck Veterinary Manual, Diarrhea in Neonatal Ruminants (calves, lambs, kids) — signs diarrhoea, dehydration,
 *            "dullness and varying degrees of weakness"; recumbency marks severity; "hypovolemic shock and death can occur
 *            in 12–24 hours". It gives no single age range for "neonatal".
 *  [WOAH]    WOAH, Foot-and-mouth disease — "blister-like sores on the tongue and lips, in the mouth… between the hooves",
 *            "highly contagious", "must be reported"; confirming a suspected case "is… a matter of urgency".
 *  [NCDC]    Government of India (NCDC and the Ministry of Environment, Forest and Climate Change), "Guidelines for
 *            Addressing Health Emergencies… Arising Out of Human-Wildlife Conflict Situations", 2023, section 5.1
 *            "Addressing Veterinary Emergencies in Domestic Animals": after attacks on "livestock, like cattle, buffaloes,
 *            sheep and goats", conditions "that need immediate treatment" include "excessive bleeding"; "massive external
 *            bleeding" is named as a reason for sudden death; "quick veterinary assistance is advised". LIMIT: it is about
 *            injuries after wildlife attacks, not about disease in general.
 *
 * Each rule says what comes from a source and what is our own conservative application decision.
 */
class AnimalHealthUrgencyService
{
    /** Reason codes saved in urgency_reasons, with the English text shown to the farmer (also the lang/bn.json key). */
    public const REASONS = [
        'breathing_hard' => 'Very hard breathing can become life-threatening quickly.',
        'cannot_stand' => 'An animal that cannot stand needs a veterinarian immediately.',
        'belly_swollen_suddenly' => 'A suddenly swollen belly can become life-threatening within hours.',
        'young_diarrhoea_severe_weakness' => 'Diarrhoea with severe weakness in a young animal can become life-threatening within a day.',
        'uncontrolled_bleeding' => 'Heavy bleeding that does not stop needs a veterinarian immediately.',
        'possible_contagious_disease' => 'Blisters or sores in the mouth or between the hooves can be a sign of a contagious disease.',
        'vet_assessment_needed' => 'A veterinarian should examine this animal. This check cannot tell that the animal is safe.',
    ];

    /**
     * @param  list<string>  $symptoms  ticked codes from AnimalHealthRecord::SYMPTOMS (already validated)
     * @param  string  $ageGroup  young | adult | not_sure
     * @return array{urgency: string, reasons: list<string>}
     */
    public function assess(array $symptoms, string $ageGroup): array
    {
        $has = fn (string $code) => in_array($code, $symptoms, true);
        $emergency = [];

        // E1 — sign from [M-BLOAT]/[NGT]; treating it as an emergency for ANY cause is our conservative decision.
        if ($has('breathing_hard')) {
            $emergency[] = 'breathing_hard';
        }
        // E2 — stated directly by [NGT] ("immediately report… unable to stand"); severity sign in [M-DIAR].
        if ($has('cannot_stand')) {
            $emergency[] = 'cannot_stand';
        }
        // E3 — sudden distension from [M-BLOAT]/[NGT]; flagging the swelling alone (without requiring distress) is ours.
        if ($has('belly_swollen_suddenly')) {
            $emergency[] = 'belly_swollen_suddenly';
        }
        // E4 — signs from [M-DIAR]. Applying it to every "young" or "not sure" age is ours: it does NOT claim the animal
        // is a newborn. Only "severely weak" counts here; "not eating" alone is not treated as severe weakness.
        if ($has('diarrhoea') && $has('severe_weakness') && in_array($ageGroup, ['young', 'not_sure'], true)) {
            $emergency[] = 'young_diarrhoea_severe_weakness';
        }

        // E6 — [NCDC] lists "excessive bleeding" among conditions of cattle and goats that "need immediate treatment",
        // but only after wildlife attacks. Treating ANY heavy bleeding that does not stop as an emergency is our own
        // conservative decision. No first-aid or treatment steps are given: the farmer is sent to a veterinarian.
        if ($has('bleeding')) {
            $emergency[] = 'uncontrolled_bleeding';
        }

        // E5 — signs from [WOAH]. It does NOT confirm foot-and-mouth disease. Urgent vet attention plus infectious-disease
        // precautions; kept as a reason even when an emergency rule also matched, so the precautions stay visible.
        $precautions = ($has('mouth_blisters') || $has('hoof_sores')) ? ['possible_contagious_disease'] : [];

        if ($emergency !== []) {
            return ['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY, 'reasons' => [...$emergency, ...$precautions]];
        }

        return ['urgency' => AnimalHealthRecord::URGENCY_VET_NEEDED, 'reasons' => $precautions !== [] ? $precautions : ['vet_assessment_needed']];
    }

    /** @param  list<string>  $reasons  @return list<string> the reason texts in the page language */
    public static function reasonTexts(array $reasons): array
    {
        return array_values(array_map(fn (string $code) => __(self::REASONS[$code]), array_filter($reasons, fn ($code) => is_string($code) && isset(self::REASONS[$code]))));
    }
}

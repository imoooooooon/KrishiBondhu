<?php

namespace Tests\Feature\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Services\AnimalHealthUrgencyService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * F17 T4: the deterministic urgency rules (approved decision table). A plain unit test: no database, no AI, no app.
 * These prove the RULES are applied as approved; they do not prove the rules are clinically correct.
 */
class AnimalHealthUrgencyServiceTest extends TestCase
{
    private const EMERGENCY = AnimalHealthRecord::URGENCY_EMERGENCY;

    private const VET_NEEDED = AnimalHealthRecord::URGENCY_VET_NEEDED;

    private function assess(array $symptoms, string $age = 'adult'): array
    {
        return (new AnimalHealthUrgencyService)->assess($symptoms, $age);
    }

    /** @return array<string, array{0: list<string>, 1: string, 2: string}> */
    public static function emergencyRules(): array
    {
        return [
            'E1 breathing very hard' => [['breathing_hard'], 'adult', 'breathing_hard'],
            'E2 cannot stand' => [['cannot_stand'], 'adult', 'cannot_stand'],
            'E3 belly suddenly swollen' => [['belly_swollen_suddenly'], 'adult', 'belly_swollen_suddenly'],
            'E4 young, diarrhoea and severe weakness' => [['diarrhoea', 'severe_weakness'], 'young', 'young_diarrhoea_severe_weakness'],
            'E4 age not sure counts as possibly young' => [['diarrhoea', 'severe_weakness'], 'not_sure', 'young_diarrhoea_severe_weakness'],
            'E6 heavy bleeding that does not stop' => [['bleeding'], 'adult', 'uncontrolled_bleeding'],
            'E6 applies to every age' => [['bleeding'], 'young', 'uncontrolled_bleeding'],
        ];
    }

    #[DataProvider('emergencyRules')]
    public function test_each_emergency_rule_on_its_own(array $symptoms, string $age, string $reason): void
    {
        $this->assertSame(['urgency' => self::EMERGENCY, 'reasons' => [$reason]], $this->assess($symptoms, $age));
    }

    public function test_e4_does_not_apply_to_an_adult(): void
    {
        $this->assertSame(['urgency' => self::VET_NEEDED, 'reasons' => ['vet_assessment_needed']], $this->assess(['diarrhoea', 'severe_weakness'], 'adult'));
    }

    /** @return array<string, array{0: list<string>}> */
    public static function partsOfE4(): array
    {
        return [
            'diarrhoea alone' => [['diarrhoea']],
            'severe weakness alone' => [['severe_weakness']],
            'diarrhoea with ordinary dullness' => [['diarrhoea', 'dull']],
        ];
    }

    #[DataProvider('partsOfE4')]
    public function test_e4_needs_both_diarrhoea_and_severe_weakness_and_dullness_is_not_severe_weakness(array $symptoms): void
    {
        $this->assertSame(self::VET_NEEDED, $this->assess($symptoms, 'young')['urgency']);
    }

    /** @return array<string, array{0: list<string>}> */
    public static function contagiousSigns(): array
    {
        return ['mouth blisters' => [['mouth_blisters']], 'hoof sores' => [['hoof_sores']], 'both' => [['mouth_blisters', 'hoof_sores']]];
    }

    #[DataProvider('contagiousSigns')]
    public function test_e5_blisters_or_hoof_sores_mean_urgent_vet_and_precautions_but_not_an_emergency(array $symptoms): void
    {
        $this->assertSame(['urgency' => self::VET_NEEDED, 'reasons' => ['possible_contagious_disease']], $this->assess($symptoms));
    }

    public function test_e5_with_an_emergency_sign_is_an_emergency_and_keeps_the_precaution_reason(): void
    {
        $this->assertSame(['urgency' => self::EMERGENCY, 'reasons' => ['cannot_stand', 'possible_contagious_disease']], $this->assess(['hoof_sores', 'cannot_stand']));
    }

    public function test_every_matching_reason_is_kept_emergencies_first(): void
    {
        $result = $this->assess(['mouth_blisters', 'bleeding', 'severe_weakness', 'diarrhoea', 'belly_swollen_suddenly', 'cannot_stand', 'breathing_hard'], 'young');

        $this->assertSame(self::EMERGENCY, $result['urgency']);
        $this->assertSame(['breathing_hard', 'cannot_stand', 'belly_swollen_suddenly', 'young_diarrhoea_severe_weakness', 'uncontrolled_bleeding', 'possible_contagious_disease'], $result['reasons']);
    }

    public function test_bleeding_together_with_blisters_is_an_emergency_and_keeps_the_precautions(): void
    {
        $this->assertSame(['urgency' => self::EMERGENCY, 'reasons' => ['uncontrolled_bleeding', 'possible_contagious_disease']], $this->assess(['hoof_sores', 'bleeding']));
    }

    public function test_a_visible_wound_alone_is_context_only_and_leads_to_the_default(): void
    {
        $this->assertSame(['urgency' => self::VET_NEEDED, 'reasons' => ['vet_assessment_needed']], $this->assess(['wound']));
    }

    /** @return array<string, array{0: list<string>, 1: string}> */
    public static function noRuleMatches(): array
    {
        return [
            'nothing ticked, adult' => [[], 'adult'],
            'nothing ticked, age not sure' => [[], 'not_sure'],
            'context-only signs' => [['coughing', 'nasal_discharge', 'wound', 'lame', 'drooling', 'dull'], 'adult'],
        ];
    }

    #[DataProvider('noRuleMatches')]
    public function test_no_matching_rule_still_means_a_vet_should_examine_the_animal_never_safe(array $symptoms, string $age): void
    {
        $result = $this->assess($symptoms, $age);

        $this->assertSame(['urgency' => self::VET_NEEDED, 'reasons' => ['vet_assessment_needed']], $result);
        $this->assertNotSame(AnimalHealthRecord::URGENCY_MONITOR, $result['urgency']);
    }

    public function test_no_combination_of_answers_ever_produces_monitor(): void
    {
        $codes = array_keys(AnimalHealthRecord::SYMPTOMS);
        foreach (['young', 'adult', 'not_sure'] as $age) {
            foreach ($codes as $one) {
                foreach ($codes as $two) {
                    $this->assertContains($this->assess(array_values(array_unique([$one, $two])), $age)['urgency'], [self::EMERGENCY, self::VET_NEEDED]);
                }
            }
        }
    }

    public function test_every_reason_code_has_a_text_and_every_rule_sign_is_on_the_checklist(): void
    {
        foreach (['breathing_hard', 'cannot_stand', 'belly_swollen_suddenly', 'diarrhoea', 'severe_weakness', 'mouth_blisters', 'hoof_sores', 'bleeding'] as $code) {
            $this->assertArrayHasKey($code, AnimalHealthRecord::SYMPTOMS);
        }
        $this->assertSame(['breathing_hard', 'cannot_stand', 'belly_swollen_suddenly', 'young_diarrhoea_severe_weakness',
            'uncontrolled_bleeding', 'possible_contagious_disease', 'vet_assessment_needed'], array_keys(AnimalHealthUrgencyService::REASONS));
    }
}

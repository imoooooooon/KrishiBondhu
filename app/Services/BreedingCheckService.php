<?php

namespace App\Services;

use App\Exceptions\BreedingCheckException;
use App\Models\Cattle;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * F9: the inbreeding warning check (SRS "BreedingCheck"). Spec: docs/features/F9-inbreeding-warnings.md §7, §9, §13.
 *
 * It compares the RECORDED families of a cow and a proposed sire through three generations (parents G1, grandparents
 * G2, great-grandparents G3), using F8's reader (LineageService::ancestors). It reports two independent findings:
 *
 *  1. Recorded relationship: the two families share a linked ancestor, or one animal appears in the other's family
 *     (for example the bull is the cow's father, even when his own parents are unknown). Identity = the same cattle
 *     record id reached through verified F8 links. Names, farm tags and semen text NEVER count as a match.
 *  2. Missing records: a branch ends before G3 because a parent is not recorded, is only text (external), or its
 *     record is unavailable. An external sire (semen reference) is one whole side that cannot be compared.
 *
 * Both can be true at once. "No recorded relationship" is only ever said together with complete coverage, and always
 * as "within three generations of recorded links": no risk score, no coefficient, no breeding advice.
 *
 * The check itself saves nothing. confirmForRecording() is the contract for the insemination service form (F7):
 * it re-runs the check under F8's herd lock inside F7's transaction and refuses stale or unacknowledged results.
 */
class BreedingCheckService
{
    /** Changes whenever the comparison rules change, so stored summaries say which rules produced them. */
    public const RULE_VERSION = 1;

    public const DEPTH = 3;

    /** How long a reviewed result can be used to record a service. */
    public const REVIEW_MINUTES = 30;

    public const SIRE_LINKED = 'linked';

    public const SIRE_EXTERNAL = 'external';

    private const SESSION_KEY = 'breeding_checks';

    public function __construct(private readonly LineageService $lineage) {}

    /**
     * Resolve the pair for a farmer's own herd. The cow: one of the farmer's ACTIVE females. The sire: one of the
     * farmer's recorded males (archived bulls too: stored semen), or an external reference. Anything else, including
     * another farmer's animal id, gets the same message as a wrong choice (no hint about who owns it).
     *
     * @return array{0: Cattle, 1: Cattle|string}
     */
    public function resolvePair(User $owner, int $cowId, string $mode, ?int $sireId, ?string $reference): array
    {
        $cow = Cattle::query()->inHerdOf($owner->id)->whereKey($cowId)->whereNull('archived_at')->where('sex', 'female')->first();
        if (! $cow) {
            throw ValidationException::withMessages(['cow_id' => __('Choose one of your active cows.')]);
        }

        if ($mode === self::SIRE_EXTERNAL) {
            return [$cow, self::normaliseReference((string) $reference)];
        }

        $sire = $sireId === null ? null : Cattle::query()->inHerdOf($owner->id)->whereKey($sireId)->where('sex', 'male')->first();
        if (! $sire || $sire->id === $cow->id) {
            throw ValidationException::withMessages(['sire_id' => __('Choose one of your recorded bulls.')]);
        }

        return [$cow, $sire];
    }

    /**
     * Compare the two recorded families. Returns a plain array (no models), so it can be compared, hashed and
     * summarised. Paths are lists of steps from the animal: ['mother', 'father'] = the mother's father (G2).
     *
     * @return array{rule_version: int, depth: int, cow_id: int, sire_mode: string, sire_id: ?int,
     *     direct: list<array{who: string, path: list<string>}>, shared: list<array{ancestor_id: int, cow_paths: list<list<string>>, sire_paths: list<list<string>>}>,
     *     cow_gaps: list<array{path: list<string>, state: string}>, sire_gaps: list<array{path: list<string>, state: string}>,
     *     sire_external: bool, related: bool, complete: bool, needs_acknowledgement: bool, digest: string}
     */
    public function assess(Cattle $cow, Cattle|string $sire): array
    {
        $cowTree = $this->lineage->ancestors($cow, self::DEPTH)['positions'];
        $sireTree = $sire instanceof Cattle ? $this->lineage->ancestors($sire, self::DEPTH)['positions'] : [];
        $cowMap = $this->pathsById($cowTree);
        $sireMap = $this->pathsById($sireTree);

        // Direct relatives: a root inside the other's family. Intersecting the two ancestor sets alone would miss this
        // (a bull recorded as the cow's father has the cow's family, not his own, as the place where he appears).
        $direct = [];
        if ($sire instanceof Cattle) {
            foreach ($cowMap[$sire->id] ?? [] as $path) {
                $direct[] = ['who' => 'sire', 'path' => $path]; // the bull is in the cow's family
            }
            foreach ($sireMap[$cow->id] ?? [] as $path) {
                $direct[] = ['who' => 'cow', 'path' => $path];  // the cow is in the bull's family
            }
        }

        // Shared ancestors: the same linked record on both sides, listed once with every path (shortest first).
        $shared = [];
        foreach (array_intersect_key($cowMap, $sireMap) as $id => $cowPaths) {
            $shared[] = ['ancestor_id' => $id, 'cow_paths' => $cowPaths, 'sire_paths' => $sireMap[$id]];
        }
        usort($shared, fn ($a, $b) => [count($a['cow_paths'][0]) + count($a['sire_paths'][0]), $a['ancestor_id']]
            <=> [count($b['cow_paths'][0]) + count($b['sire_paths'][0]), $b['ancestor_id']]);
        usort($direct, fn ($a, $b) => [count($a['path']), $a['who'], implode('.', $a['path'])] <=> [count($b['path']), $b['who'], implode('.', $b['path'])]);

        // Missing records: every slot that is not a usable link ends its branch once (F8 does not read below it).
        $gaps = fn (array $tree) => array_values(array_map(fn ($p) => ['path' => $p['path'], 'state' => $p['state']],
            array_filter($tree, fn ($p) => $p['state'] !== Cattle::PARENT_LINKED)));
        $cowGaps = $gaps($cowTree);
        $sireGaps = $gaps($sireTree);
        $sireExternal = ! $sire instanceof Cattle;

        $related = $direct !== [] || $shared !== [];
        $complete = $cowGaps === [] && ! $sireExternal && $sireGaps === [];

        $result = [
            'rule_version' => self::RULE_VERSION,
            'depth' => self::DEPTH,
            'cow_id' => $cow->id,
            'sire_mode' => $sireExternal ? self::SIRE_EXTERNAL : self::SIRE_LINKED,
            'sire_id' => $sireExternal ? null : $sire->id,
            'direct' => $direct,
            'shared' => $shared,
            'cow_gaps' => $cowGaps,
            'sire_gaps' => $sireGaps,
            'sire_external' => $sireExternal,
            'related' => $related,
            'complete' => $complete,
            'needs_acknowledgement' => $related || ! $complete,
        ];
        // The digest covers both whole recorded families (every slot), not just the headline: a grandparent swapped
        // for another one changes it even when the number of warnings stays the same.
        $result['digest'] = hash('sha256', json_encode([
            self::RULE_VERSION, $cow->id, self::sireKey($sire), $this->canonical($cowTree), $this->canonical($sireTree),
        ]));

        return $result;
    }

    /**
     * What a viewer may read. $owner = the herd's farmer: names, KB IDs and paths. Otherwise (an insemination agent
     * through F7's share): only the findings and which side is incomplete, never an ancestor the farmer did not share.
     *
     * @return array{headline: string, tone: string, relationship: list<string>, missing: list<string>, note: string}
     */
    public function summaryFor(array $result, bool $owner): array
    {
        $headline = match (true) {
            $result['related'] => __('Recorded relationship found'),
            ! $result['complete'] => __('Family records are incomplete'),
            default => __('No recorded relationship found within three generations'),
        };
        $tone = $result['related'] ? 'danger' : ($result['complete'] ? 'success' : 'warning');

        $relationship = [];
        $missing = [];
        if ($owner) {
            $names = Cattle::query()->whereIn('id', array_column($result['shared'], 'ancestor_id'))->get()->keyBy('id');
            foreach ($result['direct'] as $d) {
                $relationship[] = $d['who'] === 'sire'
                    ? __('The proposed bull is recorded in the cow’s family as her :relation.', ['relation' => self::relation($d['path'])])
                    : __('The cow is recorded in the proposed bull’s family as his :relation.', ['relation' => self::relation($d['path'])]);
            }
            foreach ($result['shared'] as $s) {
                $animal = $names->get($s['ancestor_id']);
                $relationship[] = __(':animal appears in both families: the cow’s :cow; the bull’s :sire.', [
                    'animal' => $animal ? $animal->title().' ('.$animal->displayId().')' : __('One recorded animal'),
                    'cow' => implode(', ', array_map(fn ($p) => self::relation($p), $s['cow_paths'])),
                    'sire' => implode(', ', array_map(fn ($p) => self::relation($p), $s['sire_paths'])),
                ]);
            }
            foreach (['cow' => $result['cow_gaps'], 'sire' => $result['sire_gaps']] as $side => $gaps) {
                foreach ($gaps as $gap) {
                    $missing[] = self::gapSentence($side, $gap);
                }
            }
        } else {
            if ($result['direct'] !== []) {
                $relationship[] = __('The cow and the proposed bull are recorded in each other’s family.');
            }
            if ($result['shared'] !== []) {
                $relationship[] = __('The recorded families share an ancestor.');
            }
            if ($result['cow_gaps'] !== []) {
                $missing[] = __('Some of the cow’s family records are missing.');
            }
            if ($result['sire_gaps'] !== []) {
                $missing[] = __('Some of the bull’s family records are missing.');
            }
        }
        if ($result['sire_external']) {
            $missing[] = __('The sire has no linked family record, so his family could not be compared.');
        }

        return [
            'headline' => $headline,
            'tone' => $tone,
            'relationship' => $relationship,
            'missing' => $missing,
            'note' => __('This compares recorded family links through three generations (parents, grandparents, great-grandparents). It is not a genetic test or breeding advice.'),
        ];
    }

    // ---- Binding a reviewed result to the recording step ---------------------------------------------------------

    /** Remember what this person reviewed (in their session, so two tabs keep two reviews). Returns the review token. */
    public function rememberReview(Session $session, User $actor, array $result, Cattle|string $sire): string
    {
        $token = (string) Str::uuid();
        $reviews = collect($session->get(self::SESSION_KEY, []))->take(-9)->put($token, [
            'actor_id' => $actor->id, 'cow_id' => $result['cow_id'], 'sire_key' => self::sireKey($sire),
            'digest' => $result['digest'], 'expires_at' => now()->addMinutes(self::REVIEW_MINUTES)->getTimestamp(),
        ]);
        $session->put(self::SESSION_KEY, $reviews->all());

        return $token;
    }

    /**
     * The digest this person reviewed for exactly this pair, or null: another login, another cow or sire, an expired
     * or unknown token. A null digest makes confirmForRecording() ask for a fresh review.
     */
    public function reviewedDigest(Session $session, User $actor, ?string $token, Cattle $cow, Cattle|string $sire): ?string
    {
        $review = $token === null ? null : $session->get(self::SESSION_KEY.'.'.$token);

        return $review !== null && $review['actor_id'] === $actor->id && $review['cow_id'] === $cow->id
            && $review['sire_key'] === self::sireKey($sire) && $review['expires_at'] >= now()->getTimestamp()
            ? $review['digest'] : null;
    }

    /**
     * The contract for recording a service (F7, Sajedul). Call it INSIDE the service-saving transaction, before the
     * service row is written, with the digest of the result the person reviewed (reviewedDigest()) and whether they
     * ticked "I have reviewed the family-record warnings for this pair."
     *
     *  1. Take F8's herd lock (the owner's users row), the same lock every parent change takes, so the family cannot
     *     change between this check and the commit.
     *  2. Re-run the check on the current records. A different digest (anything changed, even one grandparent) or no
     *     reviewed digest throws BreedingCheckException::changed(): nothing may be saved, show the fresh result.
     *  3. Warnings (a relationship or missing records) without acknowledgement throw ::needsAcknowledgement().
     *  4. Returns the small summary to store with that service (or revision): what the app said at the time.
     *
     * @return array{rule_version: int, depth: int, checked_at: string, sire_mode: string, direct_related: bool,
     *     shared_ancestor_count: int, cow_incomplete: bool, sire_incomplete: bool, reason_codes: list<string>,
     *     acknowledged_by: ?int, acknowledged_at: ?string, digest: string}
     */
    public function confirmForRecording(User $actor, Cattle $cow, Cattle|string $sire, ?string $reviewedDigest, bool $acknowledged): array
    {
        $this->lineage->lockHerd($cow->farmer_id);
        $current = Cattle::query()->whereKey($cow->id)->firstOrFail();
        $currentSire = $sire instanceof Cattle ? Cattle::query()->whereKey($sire->id)->firstOrFail() : $sire;
        $result = $this->assess($current, $currentSire);

        if ($reviewedDigest === null || ! hash_equals($reviewedDigest, $result['digest'])) {
            throw BreedingCheckException::changed($result);
        }
        if ($result['needs_acknowledgement'] && ! $acknowledged) {
            throw BreedingCheckException::needsAcknowledgement($result);
        }

        return self::summaryToStore($result, $result['needs_acknowledgement'] ? $actor : null);
    }

    /** The minimal summary kept with a recorded service. No names or paths: it reads the same after later F8 edits. */
    public static function summaryToStore(array $result, ?User $acknowledgedBy): array
    {
        $codes = array_values(array_filter([
            $result['direct'] !== [] ? 'direct_relative' : null,
            $result['shared'] !== [] ? 'shared_ancestor' : null,
            $result['cow_gaps'] !== [] ? 'cow_records_missing' : null,
            $result['sire_gaps'] !== [] ? 'sire_records_missing' : null,
            $result['sire_external'] ? 'sire_external' : null,
        ]));

        return [
            'rule_version' => $result['rule_version'],
            'depth' => $result['depth'],
            'checked_at' => now()->toIso8601String(),
            'sire_mode' => $result['sire_mode'],
            'direct_related' => $result['direct'] !== [],
            'shared_ancestor_count' => count($result['shared']),
            'cow_incomplete' => $result['cow_gaps'] !== [],
            'sire_incomplete' => $result['sire_gaps'] !== [] || $result['sire_external'],
            'reason_codes' => $codes,
            'acknowledged_by' => $acknowledgedBy?->id,
            'acknowledged_at' => $acknowledgedBy ? now()->toIso8601String() : null,
            'digest' => $result['digest'],
        ];
    }

    // ---- Helpers -------------------------------------------------------------------------------------------------

    /** "mother’s father" from ['mother', 'father'], in the page language. */
    public static function relation(array $path): string
    {
        return mb_strtolower(LineageService::pathLabel($path));
    }

    /** One external reference is the same input whatever its spacing or letter case (it is still never a match). */
    public static function normaliseReference(string $reference): string
    {
        return trim(preg_replace('/\s+/u', ' ', $reference));
    }

    public static function sireKey(Cattle|string $sire): string
    {
        return $sire instanceof Cattle ? 'cattle:'.$sire->id : 'ref:'.hash('sha256', mb_strtolower(self::normaliseReference($sire)));
    }

    private static function gapSentence(string $side, array $gap): string
    {
        $relation = self::relation($gap['path']);

        return match ([$side, $gap['state']]) {
            ['cow', Cattle::PARENT_UNKNOWN] => __('The cow’s :relation is not recorded, so that branch ends here.', ['relation' => $relation]),
            ['cow', Cattle::PARENT_EXTERNAL] => __('The cow’s :relation is recorded only as text, not as a linked animal, so that branch cannot be compared.', ['relation' => $relation]),
            ['sire', Cattle::PARENT_UNKNOWN] => __('The bull’s :relation is not recorded, so that branch ends here.', ['relation' => $relation]),
            ['sire', Cattle::PARENT_EXTERNAL] => __('The bull’s :relation is recorded only as text, not as a linked animal, so that branch cannot be compared.', ['relation' => $relation]),
            ['cow', 'unavailable'] => __('The record of the cow’s :relation is not available, so that branch ends here.', ['relation' => $relation]),
            default => __('The record of the bull’s :relation is not available, so that branch ends here.', ['relation' => $relation]),
        };
    }

    /**
     * Linked ancestor id => every path that reaches it, shortest first, then alphabetical (deterministic).
     *
     * @return array<int, list<list<string>>>
     */
    private function pathsById(array $positions): array
    {
        $map = [];
        foreach ($positions as $p) {
            if ($p['state'] === Cattle::PARENT_LINKED) {
                $map[$p['cattle_id']][] = $p['path'];
            }
        }
        foreach ($map as &$paths) {
            usort($paths, fn ($a, $b) => [count($a), implode('.', $a)] <=> [count($b), implode('.', $b)]);
        }

        return $map;
    }

    /** Every slot of one family as path => state:id, sorted, for the digest. External text is not included verbatim. */
    private function canonical(array $positions): array
    {
        $out = [];
        foreach ($positions as $p) {
            $out[implode('.', $p['path'])] = $p['state'].':'.($p['cattle_id'] ?? '').($p['state'] === Cattle::PARENT_EXTERNAL ? ':'.hash('sha256', (string) $p['details']) : '');
        }
        ksort($out);

        return $out;
    }
}

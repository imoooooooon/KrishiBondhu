<?php

namespace App\Http\Controllers;

use App\Http\Requests\BreedingChecks\BreedingCheckRequest;
use App\Models\Cattle;
use App\Models\Role;
use App\Services\BreedingCheckService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * F9: the farmer's breeding check (breeding-check.create, breeding-check.store; SRS "BreedingCheckController").
 * The farmer picks one of their active cows and either one of their recorded bulls or an external bull/semen reference;
 * the result is rendered on the same page ("BreedingCheckPage"). Nothing is saved: no service is recorded here.
 * Recording a service is F7 (not built yet); its form must call BreedingCheckService::confirmForRecording.
 */
class BreedingCheckController extends Controller
{
    public function __construct(private readonly BreedingCheckService $checks) {}

    /** The form. ?cattle={id} preselects that cow when it is one of the farmer's eligible cows. */
    public function create(Request $request): View
    {
        $user = $request->user();
        if (! $user->hasRole(Role::FARMER)) {
            return view('breeding-check.create', ['isFarmer' => false]);
        }

        return view('breeding-check.create', $this->choices($request) + [
            'isFarmer' => true,
            'selected' => ['cow_id' => (int) $request->query('cattle'), 'sire_mode' => BreedingCheckService::SIRE_LINKED, 'sire_id' => null, 'sire_reference' => null],
        ]);
    }

    /** Run the check and show the result under the same (still filled-in) form, so "Change sire" is one step. */
    public function store(BreedingCheckRequest $request): View
    {
        $user = $request->user();
        [$cow, $sire] = $this->checks->resolvePair($user, (int) $request->validated('cow_id'), $request->validated('sire_mode'),
            $request->validated('sire_id') !== null ? (int) $request->validated('sire_id') : null, $request->validated('sire_reference'));

        $result = $this->checks->assess($cow, $sire);

        return view('breeding-check.create', $this->choices($request) + [
            'isFarmer' => true,
            'selected' => $request->only(['cow_id', 'sire_mode', 'sire_id', 'sire_reference']),
            'cow' => $cow,
            'sire' => $sire,
            'result' => $result,
            'summary' => $this->checks->summaryFor($result, owner: true),
            // The review token the service form (F7) will send when recording this exact pair.
            'reviewToken' => $this->checks->rememberReview($request->session(), $user, $result, $sire),
        ]);
    }

    /** @return array{cows: Collection<int, Cattle>, bulls: Collection<int, Cattle>} the farmer's own eligible animals */
    private function choices(Request $request): array
    {
        $farmerId = $request->user()->id;

        return [
            'cows' => Cattle::query()->inHerdOf($farmerId)->whereNull('archived_at')->where('sex', 'female')->orderBy('farm_tag')->orderBy('id')->get(),
            // Archived bulls are included: their stored semen can still be used.
            'bulls' => Cattle::query()->inHerdOf($farmerId)->where('sex', 'male')->orderByRaw('archived_at IS NOT NULL')->orderBy('farm_tag')->orderBy('id')->get(),
        ];
    }
}

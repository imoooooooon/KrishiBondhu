<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\JobApplication;
use App\Models\MarketPrice;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Signed-in home (route dashboard). For now it shows the account and its roles.
 * Role cards linking into each workspace (IA.md §3) are added as those features are built.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user()->load('roles');

        return view('dashboard', [
            'user' => $user,
            // F11: a market price contributor's 5 latest entries (withdrawn ones are hidden by the soft delete).
            'recentPrices' => $user->hasRole(Role::PRICE_CONTRIBUTOR)
                ? MarketPrice::query()->recordedBy($user)->with('market')->orderByDesc('updated_at')->orderByDesc('id')->limit(5)->get()
                : collect(),
            // F22: complaints waiting for an administrator (only for administrators; their own conflicts are left out).
            'complaintsToReview' => $user->hasRole(Role::ADMIN)
                ? Complaint::query()->handleableBy($user)->whereIn('status', [Complaint::STATUS_SUBMITTED, Complaint::STATUS_UNDER_REVIEW])->count()
                : null,
            // F3: how many negotiations wait for this account's answer (one count query).
            'negotiationsYourTurn' => PriceOffer::query()->involving($user)->turnOf($user)->count(),
            // F21: wage offers to answer and agreed wages to confirm, per side (an account can be farmer and worker).
            'jobsYourTurn' => [
                'farmer' => $user->hasRole(Role::FARMER) ? JobApplication::query()->waitingForFarmer($user)->count() : 0,
                'worker' => $user->hasRole(Role::WORKER) ? JobApplication::query()->waitingForWorker($user)->count() : 0,
            ],
            // F5: received orders still waiting for "Start processing", per area (one grouped query).
            'ordersToProcess' => array_merge(['crop' => 0, 'supply' => 0], Order::query()->where('seller_id', $user->id)
                ->where('status', Order::STATUS_PLACED)->toBase()->selectRaw('catalog, count(*) as total')->groupBy('catalog')
                ->pluck('total', 'catalog')->map(fn ($n) => (int) $n)->all()),
        ]);
    }
}

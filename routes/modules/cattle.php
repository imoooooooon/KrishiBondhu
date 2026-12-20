<?php

use App\Http\Controllers\BreedingCheckController;
use App\Http\Controllers\CattleAgentAccessController;
use App\Http\Controllers\CattleController;
use App\Http\Controllers\CattleHealthEntryController;
use App\Http\Controllers\CattlePhotoController;
use App\Http\Controllers\InseminationCorrectionController;
use App\Http\Controllers\InseminationCreateController;
use App\Http\Controllers\LineageController;
use App\Http\Controllers\PlannedController;
use App\Http\Controllers\PregnancyReadController;
use App\Http\Controllers\PregnancyWriteController;
use Illuminate\Support\Facades\Route;

/*
| Cattle profiles, insemination records, lineage, breeding checks, pregnancy.
| IA.md §5.4. Features: F6–F10.
| Access: farmer role for own cattle; insemination agents only for cattle a farmer has shared with them.
*/

// Digital cattle profiles — F6. Private: signed in here; the Farmer role and ownership are checked by CattlePolicy.
// Writes are rate limited per account: 10 registrations and 30 other changes per minute.
Route::middleware('auth')->group(function () {
    Route::resource('cattle', CattleController::class)->parameters(['cattle' => 'cattle'])->only(['index', 'create', 'show', 'edit']);
    Route::post('/cattle', [CattleController::class, 'store'])->middleware('throttle:10,1,cattle-create')->name('cattle.store');
    Route::match(['put', 'patch'], '/cattle/{cattle}', [CattleController::class, 'update'])->middleware('throttle:30,1,cattle-change')->name('cattle.update');
    Route::delete('/cattle/{cattle}', [CattleController::class, 'destroy'])->middleware('throttle:30,1,cattle-change')->name('cattle.destroy');

    Route::get('/cattle/{cattle}/photo/{variant}', [CattlePhotoController::class, 'show'])->whereIn('variant', ['thumb', 'display'])->name('cattle.photo');

    Route::get('/cattle/{cattle}/health-history/create', [CattleHealthEntryController::class, 'create'])->name('cattle.health-history.create');
    Route::post('/cattle/{cattle}/health-history', [CattleHealthEntryController::class, 'store'])->middleware('throttle:30,1,cattle-change')->name('cattle.health-history.store');
    Route::get('/cattle/{cattle}/health-history/{entry}/edit', [CattleHealthEntryController::class, 'edit'])->name('cattle.health-history.edit');
    Route::match(['put', 'patch'], '/cattle/{cattle}/health-history/{entry}', [CattleHealthEntryController::class, 'update'])->middleware('throttle:30,1,cattle-change')->name('cattle.health-history.update');
});

// Parentage and family tree — F8. Private like F6: signed in here; the Farmer role and ownership are checked by
// CattlePolicy (another farmer gets 404). Parent changes share F6's limit of 30 changes per minute per account.
Route::middleware('auth')->group(function () {
    Route::get('/cattle/{cattle}/family-tree', [LineageController::class, 'show'])->name('cattle.family-tree');
    Route::put('/cattle/{cattle}/parents', [LineageController::class, 'updateParents'])
        ->middleware('throttle:30,1,cattle-change')->name('cattle.parents.update');
});

// Farmer shares a cow with an insemination agent — F7
Route::middleware('auth')->group(function () {
    Route::post('/cattle/{cattle}/agents', [CattleAgentAccessController::class, 'store'])->middleware('throttle:30,1,cattle-agent')->name('cattle.agents.store');
    Route::delete('/cattle/{cattle}/agents/{agent}', [CattleAgentAccessController::class, 'destroy'])->middleware('throttle:30,1,cattle-agent')->name('cattle.agents.destroy');
    Route::get('/cattle/{cattle}/inseminations', [CattleAgentAccessController::class, 'history'])->name('cattle.inseminations.index');
});

// Insemination service records (history kept; no delete) — F7
Route::middleware('auth')->group(function () {
    Route::get('/cattle/{cattle}/inseminations/create', [InseminationCreateController::class, 'create'])->name('cattle.inseminations.create');
    Route::post('/cattle/{cattle}/inseminations', [InseminationCreateController::class, 'store'])->middleware('throttle:30,1,insemination-create')->name('cattle.inseminations.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/inseminations/{insemination}', [InseminationCorrectionController::class, 'show'])->name('inseminations.show');
    Route::get('/inseminations/{insemination}/edit', [InseminationCorrectionController::class, 'edit'])->name('inseminations.edit');
    Route::match(['put', 'patch'], '/inseminations/{insemination}', [InseminationCorrectionController::class, 'update'])->middleware('throttle:30,1,insemination-correction')->name('inseminations.update');
});

// Agent workspace — F7
Route::get('/agent/cattle', [CattleAgentAccessController::class, 'workspace'])->middleware('auth')->name('agent.cattle.index');
Route::get('/agent/inseminations', PlannedController::class)->name('agent.inseminations.index');

// Inbreeding warnings before a service — F9. Signed in here; the farmer checks their own cow and bull (or an
// external bull/semen reference). Nothing is saved. 30 checks per minute per account.
// The F7 service form runs the same check: BreedingCheckService::confirmForRecording.
Route::middleware('auth')->group(function () {
    Route::get('/breeding-check', [BreedingCheckController::class, 'create'])->name('breeding-check.create');
    Route::post('/breeding-check', [BreedingCheckController::class, 'store'])
        ->middleware('throttle:30,1,breeding-check')->name('breeding-check.store');
});

// Pregnancy and calving — F10 (reminders: reminders.index in account.php)
Route::middleware('auth')->group(function () {
    // History, details and editing remain planned until their pages are implemented.
    Route::resource('cattle.pregnancies', PlannedController::class)->shallow()->only(['index', 'show', 'edit']);
    Route::get('/cattle/{cattle}/pregnancies/create', [PregnancyReadController::class, 'create'])->name('cattle.pregnancies.create');
    Route::post('/cattle/{cattle}/pregnancies', [PregnancyWriteController::class, 'store'])->middleware('throttle:30,1,pregnancy-change')->name('cattle.pregnancies.store');
    Route::match(['put', 'patch'], '/pregnancies/{pregnancy}', [PregnancyWriteController::class, 'update'])->middleware('throttle:30,1,pregnancy-change')->name('pregnancies.update');
    Route::post('/pregnancies/{pregnancy}/calving', [PregnancyWriteController::class, 'calving'])->middleware('throttle:30,1,pregnancy-change')->name('pregnancies.calving');
});

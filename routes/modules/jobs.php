<?php

use App\Http\Controllers\BookingController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\FarmJobController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\WorkerGroupController;
use Illuminate\Support\Facades\Route;

/*
| Farm jobs, applications, worker groups, bookings and complaints.
| IA.md §5.7. Features: F20–F22.
| Access: job search is public; applying needs the agricultural worker role; /farmer/jobs/* needs the farmer role.
*/

// Job search (public) — F20
Route::get('/jobs', [FarmJobController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{job}', [FarmJobController::class, 'show'])->name('jobs.show');

// Farmer: post and manage own jobs — F20. Signed in here; the Farmer role and ownership are checked by FarmJobPolicy.
// There is no delete route: a job is closed instead, so F21 applications and bookings can keep pointing at it.
Route::middleware('auth')->group(function () {
    Route::get('/farmer/jobs', [FarmJobController::class, 'myJobs'])->name('farmer.jobs.index');
    Route::get('/farmer/jobs/create', [FarmJobController::class, 'create'])->name('farmer.jobs.create'); // before {job}
    Route::post('/farmer/jobs', [FarmJobController::class, 'store'])->name('farmer.jobs.store');
    Route::get('/farmer/jobs/{job}', [FarmJobController::class, 'show'])->name('farmer.jobs.show');
    Route::get('/farmer/jobs/{job}/edit', [FarmJobController::class, 'edit'])->name('farmer.jobs.edit');
    Route::match(['put', 'patch'], '/farmer/jobs/{job}', [FarmJobController::class, 'update'])->name('farmer.jobs.update');
    Route::patch('/farmer/jobs/{job}/close', [FarmJobController::class, 'close'])->name('farmer.jobs.close');
});

// Applications, wage agreement and booking — F21. Signed in; roles, ownership and roster membership are checked by
// JobApplicationPolicy, BookingPolicy and FarmJobPolicy::manageBookings. scopeBindings(): an {application} that does
// not belong to {job} (or a {membership} not in {group}) is "404 Not Found".
Route::middleware('auth')->group(function () {
    Route::post('/jobs/{job}/applications', [JobApplicationController::class, 'store'])
        ->middleware('throttle:10,1,job-application-create')->name('jobs.applications.store');
    Route::get('/farmer/jobs/{job}/applications', [JobApplicationController::class, 'farmerIndex'])->name('farmer.jobs.applications.index');
    Route::scopeBindings()->group(function () {
        Route::get('/farmer/jobs/{job}/applications/{application}', [JobApplicationController::class, 'farmerShow'])->name('farmer.jobs.applications.show');
        Route::patch('/farmer/jobs/{job}/applications/{application}', [JobApplicationController::class, 'farmerUpdate'])->name('farmer.jobs.applications.update');
    });
    Route::post('/farmer/jobs/{job}/bookings', [BookingController::class, 'store'])->name('farmer.jobs.bookings.store');
    Route::get('/worker/applications', [JobApplicationController::class, 'index'])->name('worker.applications.index');
    Route::get('/worker/applications/{application}', [JobApplicationController::class, 'show'])->name('worker.applications.show');
    Route::patch('/worker/applications/{application}', [JobApplicationController::class, 'update'])->name('worker.applications.update');

    // Worker groups led by a group leader. Members join by accepting an invitation.
    Route::resource('worker/groups', WorkerGroupController::class)->names('worker.groups')->parameters(['groups' => 'group']);
    // Throttled: the answer tells whether a number belongs to a worker account, so it must not be usable to scan numbers.
    Route::post('/worker/groups/{group}/members', [WorkerGroupController::class, 'invite'])
        ->middleware('throttle:10,1,worker-group-invite')->name('worker.groups.members.store');
    Route::patch('/worker/groups/{group}/membership', [WorkerGroupController::class, 'accept'])->name('worker.groups.membership.update');
    Route::delete('/worker/groups/{group}/members/{membership}', [WorkerGroupController::class, 'removeMember'])
        ->scopeBindings()->name('worker.groups.members.destroy');

    // Bookings (farmer and worker views).
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{booking}/completion', [BookingController::class, 'reportCompletion'])->name('bookings.completion.store');
    Route::patch('/bookings/{booking}/completion', [BookingController::class, 'confirmCompletion'])->name('bookings.completion.update');
});

// Job complaints (users) — F22. Admin handling is in admin.php. Signed in; ComplaintPolicy checks that the person
// took part in the job or booking (to complain) or wrote the complaint (to read it). Others get 404.
Route::middleware('auth')->group(function () {
    Route::get('/complaints', [ComplaintController::class, 'index'])->name('complaints.index');
    Route::get('/complaints/create', [ComplaintController::class, 'create'])->name('complaints.create'); // before {complaint}
    Route::post('/complaints', [ComplaintController::class, 'store'])
        ->middleware('throttle:10,1,complaint-create')->name('complaints.store');
    Route::get('/complaints/{complaint}', [ComplaintController::class, 'show'])->name('complaints.show');
});

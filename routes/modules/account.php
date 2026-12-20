<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlannedController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\VoiceTranscriptionController;
use Illuminate\Support\Facades\Route;

/*
| Accounts, roles, preferences, notifications, reminders and voice.
| IA.md §5.2. Supporting: login/registration are not counted as features.
| Features: F24 (language, low-data preferences), F23 (voice), F10/F19 (reminders).
| Access: the guest and session groups below have their middleware. The other account routes get
| middleware('auth') when their pages are built (IA.md §6 step 4).
*/

// Authentication (guest): signed-in users are sent to the dashboard.
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
    Route::get('/forgot-password', PlannedController::class)->name('password.request');
    Route::post('/forgot-password', PlannedController::class)->name('password.email');
    Route::get('/reset-password/{token}', PlannedController::class)->name('password.reset');
    Route::post('/reset-password', PlannedController::class)->name('password.update');
});

// Session (auth): guests are sent to the login page.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
});

// Account (auth)
Route::get('/account/profile', PlannedController::class)->name('profile.edit');
Route::patch('/account/profile', PlannedController::class)->name('profile.update');
Route::get('/account/roles', PlannedController::class)->name('roles.index');
Route::post('/account/roles', PlannedController::class)->name('roles.store');
Route::delete('/account/roles/{role}', PlannedController::class)->name('roles.destroy');
Route::middleware('auth')->group(function () {
    Route::get('/account/preferences', [PreferenceController::class, 'edit'])->name('preferences.edit');        // F24
    Route::patch('/account/preferences', [PreferenceController::class, 'update'])->name('preferences.update');  // F24
});

// Language switch (guest and auth)
Route::post('/preferences/locale', LocaleController::class)->name('preferences.locale');     // F24

// In-site notifications and reminders (auth)
// Keep F10/F19 reminders in the notification center alongside job activity.
Route::get('/notifications', [ReminderController::class, 'index'])->middleware('auth')->name('notifications.index');
Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->middleware('auth')->name('notifications.read');
Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->middleware('auth')->name('notifications.read-all');
Route::middleware('auth')->group(function () {
    Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');                  // F10, F19
    Route::patch('/reminders/{reminder}/done', [ReminderController::class, 'complete'])->name('reminders.complete'); // F10, F19
});

// Bangla voice (auth; JSON responses for the browser, not a separate API)
Route::post('/voice/transcribe', VoiceTranscriptionController::class)
    ->middleware(['auth', 'throttle:10,1,voice-transcribe'])->name('voice.transcribe');      // F23
Route::post('/voice/speak', PlannedController::class)->name('voice.speak');                  // F23

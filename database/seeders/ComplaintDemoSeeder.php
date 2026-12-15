<?php

namespace Database\Seeders;

use App\Models\FarmJob;
use App\Models\Role;
use App\Services\WorkerBookingService;
use Illuminate\Database\Seeder;

/**
 * F22 demo (development and the viva only). DELETE BEFORE RELEASE.
 *     php artisan db:seed --class=ComplaintDemoSeeder      (after FarmJobDemoSeeder; DemoSeeder runs both)
 *
 * Adds a demo ADMINISTRATOR account (01700000014). The administrator role can never be chosen at sign-up, and nothing in
 * the app grants it; outside demo data the team gives it to a real account by hand (docs/features/F22-job-complaints.md §12).
 * Also books Rafiq (01700000003) on Karim's "Harvest Aman rice" job through the real F21 service (apply, Karim accepts,
 * Karim confirms), so a booking exists to complain about. No complaints are added: the demo sends them live.
 */
class ComplaintDemoSeeder extends Seeder
{
    use DemoAccounts;

    public function run(WorkerBookingService $bookings): void
    {
        if ($this->refuseInProduction()) {
            return;
        }

        $this->demoUser('01700000014', 'Demo Administrator', [Role::ADMIN]);

        $karim = $this->demoUser('01700000001', 'Karim Mia (demo farmer)', [Role::FARMER]);
        $rafiq = $this->demoUser('01700000003', 'Rafiq Islam (demo worker)', [Role::WORKER]);
        $job = FarmJob::query()->where('farmer_id', $karim->id)->where('title', 'Harvest Aman rice, 3 bigha')->available()->first();

        if ($job === null) {
            $this->command?->warn('F22 demo booking skipped: run FarmJobDemoSeeder first (Karim\'s "Harvest Aman rice" job must be open).');
        } elseif ($job->applications()->where('applicant_id', $rafiq->id)->exists()) {
            $this->command?->info('F22 demo booking already exists.');
        } else {
            $application = $bookings->apply($rafiq, $job, ['amount' => '700', 'wage_basis' => 'daily', 'unit_label' => null, 'task_scope' => null], null);
            $bookings->respond($karim, $application, 'accept', $application->pendingOffer()->id);
            $booking = $bookings->confirm($karim, $job, $application->id);
            $this->command?->info("F22 demo: Rafiq is booked on {$booking->reference()}.");
        }

        $this->command?->info('F22 demo administrator: 01700000014, password "password".');
    }
}

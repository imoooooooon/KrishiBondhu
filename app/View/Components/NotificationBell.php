<?php

namespace App\View\Components;

use App\Models\CropListing;
use App\Notifications\JobActivity;
use Illuminate\View\Component;
use Illuminate\View\View;

class NotificationBell extends Component
{
    public function render(): View
    {
        $inbox = JobActivity::inbox(request()->user());
        $count = (clone $inbox)->whereNull('read_at')->count();
        $badge = $count ? CropListing::localiseDigits($count > 99 ? '99+' : (string) $count) : null;
        $updates = $inbox->limit(5)->get();

        return view('notifications.bell', compact('updates', 'badge'));
    }
}

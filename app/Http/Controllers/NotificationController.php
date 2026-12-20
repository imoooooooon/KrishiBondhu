<?php

namespace App\Http\Controllers;

use App\Notifications\JobActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function read(Request $request, string $notification): RedirectResponse
    {
        $item = JobActivity::inbox($request->user())->findOrFail($notification);
        $item->markAsRead();

        if ($request->boolean('open')) {
            return redirect()->route($item->data['route'], $item->data['parameters']);
        }

        return back(fallback: route('notifications.index'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        JobActivity::inbox($request->user())->reorder()->whereNull('read_at')->update(['read_at' => now()]);

        return back(fallback: route('notifications.index'));
    }
}

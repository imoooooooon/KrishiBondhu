<?php

namespace App\Http\Controllers;

use App\Http\Requests\Account\UpdatePreferencesRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The signed-in user's own preferences (F24): low-data mode. The language switch has its own LocaleController. */
class PreferenceController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.preferences', ['user' => $request->user()]);
    }

    public function update(UpdatePreferencesRequest $request): RedirectResponse
    {
        $lowData = $request->boolean('low_data_mode');
        $request->user()->update(['low_data_mode' => $lowData]);

        return redirect()->route('preferences.edit')
            ->with('status', $lowData ? __('Low-data mode is on.') : __('Low-data mode is off.'));
    }
}

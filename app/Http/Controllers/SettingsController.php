<?php

namespace App\Http\Controllers;

use App\Models\PublicationSlot;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SettingsController extends Controller
{
    public function index()
    {
        $slots = PublicationSlot::orderBy('weekday')->orderBy('time_of_day')->get();
        $settings = Setting::orderBy('key')->get();

        return view('l5.pages.settings', [
            'slots' => $slots,
            'settings' => $settings,
            'pacer' => [
                'min_interval_minutes' => config('ytauto.publish.min_interval_minutes'),
                'daily_cap_per_account' => config('ytauto.publish.daily_cap_per_account'),
                'max_attempts' => config('ytauto.publish.max_attempts'),
            ],
        ]);
    }

    public function storeSlot(Request $request)
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'in:fr,ar'],
            'platform' => ['nullable', 'in:facebook,instagram,tiktok,linkedin'],
            'weekday' => ['required', 'integer', 'between:0,6'],
            'time_of_day' => ['required', 'date_format:H:i'],
            'max_posts' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        PublicationSlot::updateOrCreate(
            [
                'locale' => $validated['locale'] ?? null,
                'platform' => $validated['platform'] ?? null,
                'weekday' => $validated['weekday'],
                'time_of_day' => $validated['time_of_day'],
            ],
            ['max_posts' => $validated['max_posts'], 'is_active' => true]
        );

        return back()->with('status', 'Slot L5 enregistre.');
    }

    public function toggleSlot(int $slotId)
    {
        $slot = PublicationSlot::findOrFail($slotId);
        $slot->is_active = ! $slot->is_active;
        $slot->save();
        return back()->with('status', 'Slot '.($slot->is_active ? 'active' : 'desactive').'.');
    }

    public function deleteSlot(int $slotId)
    {
        PublicationSlot::findOrFail($slotId)->delete();
        return back()->with('status', 'Slot supprime (operateur).');
    }

    /** Parametre metier (json value). */
    public function updateSetting(Request $request)
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:190'],
            'value' => ['required', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        Setting::updateOrCreate(
            ['key' => $validated['key']],
            [
                'value' => json_decode($validated['value']) ?? $validated['value'],
                'type' => gettype(json_decode($validated['value']) ?? $validated['value']),
                'description' => $validated['description'] ?? null,
            ]
        );

        return back()->with('status', 'Parametre enregistre.');
    }
}

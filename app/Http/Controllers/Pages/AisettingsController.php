<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\AiSettings;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;

/**
 * POST /generalset/ai — the "AI Assistant" settings of Settings > General (PORT-ERA ADDITION, no
 * legacy counterpart). The AI Assistant tab is now part of the one /generalset form, whose Save
 * calls saveRequest() below (GeneralsetController::store()); this route stays for the tab's
 * "Remove policy" button and anything else that posts here. The same AiSettings::save() backs the
 * Filament General Settings page.
 */
class AisettingsController extends PageController
{
    public function store(Request $request)
    {
        abort_unless(LegacyAccess::allows('generalset'), 403);

        if ($request->has('remove_ai_policy')) {
            AiSettings::removePolicy();

            return redirect('/generalset#ai');
        }

        $error = self::saveRequest($request);
        if ($error !== null) {
            return swal_redirect('Please try again !', $error, 'error', '/generalset#ai');
        }

        return redirect('/generalset#ai');
    }

    /** Save the AI Assistant fields of a Classic request; returns an error message, or null when saved. */
    public static function saveRequest(Request $request): ?string
    {
        $input = $request->all();
        // the commands table sends nothing once every row is removed: the marker says "save the (empty) list"
        if ($request->has('ai_commands_form')) {
            $input['ai_commands'] = (array) $request->input('ai_commands', []);
        }

        return AiSettings::saveUploaded($input, $request->file('ai_policy_file'));
    }
}

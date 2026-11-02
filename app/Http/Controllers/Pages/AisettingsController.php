<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\AiSettings;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;

/**
 * POST /generalset/ai — the "AI Assistant" card of Settings > General (PORT-ERA ADDITION, no
 * legacy counterpart). A form of its own, so generalset.php's own form and GeneralsetController
 * stay as ported; the same AiSettings::save() backs the Filament General Settings section.
 */
class AisettingsController extends PageController
{
    public function store(Request $request)
    {
        abort_unless(LegacyAccess::allows('generalset'), 403);

        if ($request->has('remove_ai_policy')) {
            AiSettings::removePolicy();

            return redirect('/generalset#ai-assistant');
        }

        $input = $request->all();
        // the commands table sends nothing once every row is removed: the marker says "save the (empty) list"
        if ($request->has('ai_commands_form')) {
            $input['ai_commands'] = (array) $request->input('ai_commands', []);
        }

        $error = AiSettings::saveUploaded($input, $request->file('ai_policy_file'));
        if ($error !== null) {
            return swal_redirect('Please try again !', $error);
        }

        return redirect('/generalset#ai-assistant');
    }
}

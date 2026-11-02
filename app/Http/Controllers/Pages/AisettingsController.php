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

        $error = AiSettings::saveUploaded($request->all(), $request->file('ai_policy_file'));
        if ($error !== null) {
            return swal_redirect('Please try again !', $error);
        }

        return redirect('/generalset#ai-assistant');
    }
}

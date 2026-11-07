<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\AiSettings;
use Illuminate\Http\Request;

/**
 * AI Assistant (/aiassistant) — PORT-ERA FEATURE, NO LEGACY FILE. The chat itself is the shared
 * partial ai.partials.chat + public/assets/js/ai-chat.js, also used by App\Filament\Pages\AiAssistant;
 * the endpoints are App\Http\Controllers\Ai\AiChatController. Opened by the auto-discovered
 * page.aiassistant permission.
 */
class AiassistantController extends PageController
{
    public function index(Request $request)
    {
        return view('pages.aiassistant', [
            'aiReady' => AiSettings::ready(),
            'aiEnabled' => AiSettings::enabled(),
        ]);
    }
}

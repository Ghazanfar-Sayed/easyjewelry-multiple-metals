<?php

namespace App\Filament\Pages;

use App\Services\Ai\AiSettings;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use UnitEnum;

/**
 * AI Assistant (port-era, twin of the classic /aiassistant): the shared chat partial
 * (resources/views/ai/partials/chat.blade.php + public/assets/js/ai-chat.js) inside the panel.
 * Opened by the page.aiassistant permission.
 */
class AiAssistant extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'AI Assistant';

    protected static ?string $navigationLabel = 'Ask the Assistant';

    protected static ?string $title = 'AI Assistant';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'ai-assistant';

    protected string $view = 'filament.pages.ai-assistant';

    protected Width|string|null $maxContentWidth = Width::Full;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('aiassistant');
    }

    protected function getViewData(): array
    {
        return [
            'aiReady' => AiSettings::ready(),
            'aiEnabled' => AiSettings::enabled(),
            'usageUrl' => AiUsage::getUrl(),
        ];
    }
}

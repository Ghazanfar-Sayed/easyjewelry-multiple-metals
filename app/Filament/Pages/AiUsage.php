<?php

namespace App\Filament\Pages;

use App\Services\Ai\UsageReport;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * AI Usage & Cost (port-era, twin of the classic /aiusage): what the AI Assistant cost in a period,
 * per day, user and model, the cache hit rate and the most expensive questions (UsageReport).
 * Opened by the page.aiusage permission; "AI Assistant: costs of all users" shows everyone.
 */
class AiUsage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'AI Assistant';

    protected static ?string $navigationLabel = 'Usage & Cost';

    protected static ?string $title = 'AI Usage & Cost';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'ai-usage';

    protected string $view = 'filament.pages.ai-usage';

    public string $fromdate = '';

    public string $todate = '';

    public ?string $user = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('aiusage');
    }

    public function mount(): void
    {
        $this->fromdate = now()->startOfMonth()->format('Y-m-d');
        $this->todate = now()->format('Y-m-d');
    }

    protected function getViewData(): array
    {
        $from = todbdate($this->fromdate, now()->startOfMonth()->format('Y-m-d'));
        $to = todbdate($this->todate, now()->format('Y-m-d'));

        return ['usage' => UsageReport::build($from, $to, filled($this->user) ? (int) $this->user : null)];
    }
}

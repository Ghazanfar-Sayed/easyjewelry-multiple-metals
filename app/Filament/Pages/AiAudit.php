<?php

namespace App\Filament\Pages;

use App\Services\Ai\AiAudit as AuditTrail;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * AI Audit Log (port-era, twin of the classic /aiaudit): every question, answer, tool call,
 * refusal, budget stop, report print / download, "/go" navigation and settings change of the AI
 * Assistant (App\Services\Ai\AiAudit). ?conversation=N is one chat's transcript, deleted chats included.
 */
class AiAudit extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'AI Assistant';

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $title = 'AI Audit Log';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'ai-audit';

    protected string $view = 'filament.pages.ai-audit';

    public string $fromdate = '';

    public string $todate = '';

    public ?string $user = null;

    public ?string $event = null;

    public ?string $outcome = null;

    #[Url]
    public ?int $conversation = null;

    public static function canAccess(): bool
    {
        return AuditTrail::allowed();
    }

    public function mount(): void
    {
        $this->fromdate = now()->subDays(30)->format('Y-m-d');
        $this->todate = now()->format('Y-m-d');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        $filters = [
            'from' => todbdate($this->fromdate, now()->subDays(30)->format('Y-m-d')),
            'to' => todbdate($this->todate, now()->format('Y-m-d')),
            'user' => filled($this->user) ? (int) $this->user : null,
            'event' => $this->event ?: null,
            'outcome' => $this->outcome ?: null,
            'conversation' => $this->conversation,
        ];

        return [
            'rows' => AuditTrail::search($filters),
            'chat' => $this->conversation ? DB::table('tbl_ai_conversation')->where('id', $this->conversation)->first() : null,
            'users' => DB::table('tbl_ai_audit')->distinct()->pluck('userid')->mapWithKeys(fn ($id) => [$id => DB::table('tbl_user')->where('userid', $id)->value('username') ?? '#'.$id])->all(),
        ];
    }
}

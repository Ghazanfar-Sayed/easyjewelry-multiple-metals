<?php

namespace App\Filament\Pages;

use App\Services\AuditTrail;
use App\Services\ChangeLog;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "System Audit Log" (FTA plan F17, admin only): changes to settings, parties, branches, users, roles,
 * VAT codes, currencies, accounts and VAT returns, logins and failed logins, and the FTA files handed
 * out (App\Services\ChangeLog). The CSV comes from the classic /systemauditlog.
 */
class SystemAuditLog extends Page
{
    public const MAX_ROWS = 500;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?string $navigationLabel = 'System Audit Log';

    protected static ?string $title = 'System Audit Log';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'system-audit-log';

    protected string $view = 'filament.pages.system-audit-log';

    #[Url]
    public string $period = 'today';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url]
    public string $area = '';

    #[Url]
    public string $action = '';

    #[Url]
    public int $user = 0;

    #[Url]
    public string $search = '';

    public static function canAccess(): bool
    {
        return Legacy::role() === 1;
    }

    /** @return array{0: string, 1: string} */
    public function range(): array
    {
        return AuditTrail::range(array_key_exists($this->period, AuditTrail::PERIODS) ? $this->period : 'today', $this->from, $this->to);
    }

    private function filters(): array
    {
        return ['area' => $this->area, 'action' => $this->action, 'user' => $this->user, 'search' => $this->search];
    }

    /** @return array{rows: list<object>, total: int} */
    public function log(): array
    {
        [$from, $to] = $this->range();
        $query = ChangeLog::query($from, $to, $this->filters());

        return ['rows' => (clone $query)->limit(self::MAX_ROWS)->get()->all(), 'total' => (clone $query)->count()];
    }

    /** @return array<string, string> */
    public function periods(): array
    {
        return AuditTrail::PERIODS;
    }

    /** @return list<string> */
    public function areas(): array
    {
        return ChangeLog::areas();
    }

    /** @return list<string> */
    public function actions(): array
    {
        return ChangeLog::ACTIONS;
    }

    /** @return array<int, string> */
    public function users(): array
    {
        return DB::table('tbl_user')->orderBy('username')->pluck('username', 'userid')->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => url('/systemauditlog').'?'.http_build_query(array_filter([
                    'period' => $this->period, 'from' => $this->period === 'custom' ? $this->from : null, 'to' => $this->period === 'custom' ? $this->to : null,
                    'area' => $this->area, 'action' => $this->action, 'user' => $this->user ?: null, 'search' => $this->search, 'export' => 'csv',
                ]))),
        ];
    }
}

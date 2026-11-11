<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Support\LegacyOptions;
use App\Services\TrialBalanceService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > General Ledger" (FTA plan F14; QuickBooks has the same report): every posting of the
 * period, account by account, with the balance at the start, a running balance and the closing
 * balance — the Trial Balance's postings line by line (TrialBalanceService::ledger()), so the two
 * reports agree. The classic page /generalledger shows the same.
 */
class GeneralLedger extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'General Ledger';

    protected static ?string $title = 'General Ledger';

    protected static ?int $navigationSort = 18;

    protected static ?string $slug = 'reports/general-ledger';

    protected string $view = 'filament.pages.reports.general-ledger';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $account = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-m-01');
        $this->todate ??= date('Y-m-d');
    }

    public function ledger(): array
    {
        $branch = Legacy::branch() != 0 ? Legacy::branch() : ($this->branch ?: null);

        return app(TrialBalanceService::class)->ledger($this->fromdate, $this->todate, $branch);
    }

    /** @return array<int|string, string> */
    public function branches(): array
    {
        return Legacy::branch() == 0 ? LegacyOptions::branches() : [];
    }
}

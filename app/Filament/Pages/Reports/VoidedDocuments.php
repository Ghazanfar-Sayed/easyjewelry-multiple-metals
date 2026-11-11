<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VoidRegister;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Reports > Voided Documents" (FTA plan F16): the register of voided invoices, returns and bills
 * (App\Support\VoidRegister) — the classic page /voideddocuments shows the same.
 */
class VoidedDocuments extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'VAT Reports';

    protected static ?string $navigationLabel = 'Voided Documents';

    protected static ?string $title = 'Voided Documents';

    protected static ?int $navigationSort = 32;

    protected static ?string $slug = 'reports/voided-documents';

    protected string $view = 'filament.pages.reports.voided-documents';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $branch = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-01-01');
        $this->todate ??= date('Y-m-d');
    }

    /** @return list<object> */
    public function rows(): array
    {
        $branch = Legacy::branch() != 0 ? Legacy::branch() : ($this->branch ?: null);

        return VoidRegister::list($this->fromdate, $this->todate, $branch);
    }

    /** @return array<int|string, string> */
    public function branches(): array
    {
        return Legacy::branch() == 0 ? LegacyOptions::branches() : [];
    }
}

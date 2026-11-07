<?php

namespace App\Filament\Resources\Invoices\Widgets;

use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Support\InvoiceMath;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Reactive;

/**
 * includes/partybalance.php on the Filament invoice pages: the metal and currency balance of the
 * customer chosen in the form. The page passes the customer down, so the figures follow the select
 * (ShowsPartyBalance).
 */
class PartyBalance extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 2;

    #[Reactive]
    public ?int $party = null;

    protected function getHeading(): ?string
    {
        return $this->party ? 'Balance of '.InvoiceForm::partyBalance($this->party)[0] : 'Customer balance';
    }

    protected function getStats(): array
    {
        if (! $this->party) {
            return [
                Stat::make('Metal balance', '-')->icon(Heroicon::OutlinedScale)->description('Appears after choosing a customer.'),
                Stat::make('Currency balance', '-')->icon(Heroicon::OutlinedBanknotes)->description('Appears after choosing a customer.'),
            ];
        }

        $balance = InvoiceForm::partyBalance($this->party);

        return [
            Stat::make('Metal balance', number_format($balance[1], InvoiceMath::weightAccuracy()).' g')->icon(Heroicon::OutlinedScale),
            Stat::make('Currency balance', number_format($balance[2], InvoiceMath::amountAccuracy()).' '.$balance[4])->icon(Heroicon::OutlinedBanknotes),
        ];
    }
}

<?php

namespace App\Filament\Resources\Invoices\Widgets;

use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Support\InvoiceMath;
use App\Services\PartyBalanceService;
use App\Support\Metal;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Reactive;

/**
 * includes/partybalance.php on the Filament document pages (invoices, bills, credit and debit
 * notes): the balance of every metal and the currency balance of the party chosen in the form, one
 * card per metal, never a lumped total. The page passes the party (and what to call it: customer /
 * supplier) down, so the figures follow the select (ShowsPartyBalance).
 */
class PartyBalance extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = 2;

    #[Reactive]
    public ?int $party = null;

    /** What the page calls its party: 'customer' (invoice, credit note) or 'supplier' (bill, debit note). */
    public string $role = 'customer';

    protected function getHeading(): ?string
    {
        return $this->party ? 'Balance of '.InvoiceForm::partyBalance($this->party)[0] : ucfirst($this->role).' balance';
    }

    protected function getStats(): array
    {
        if (! $this->party) {
            return [
                Stat::make('Metal balance', '-')->icon(Heroicon::OutlinedScale)->description('Appears after choosing a '.$this->role.'.'),
                Stat::make('Currency balance', '-')->icon(Heroicon::OutlinedBanknotes)->description('Appears after choosing a '.$this->role.'.'),
            ];
        }

        $balance = InvoiceForm::partyBalance($this->party);
        $metals = PartyBalanceService::metalBalances([$this->party])[$this->party] ?? [];

        $stats = [];
        foreach (Metal::all() as $metalId => $metal) {
            $grams = (float) ($metals[$metalId] ?? 0);

            $stats[] = Stat::make($metal->name.' balance', number_format($grams, InvoiceMath::weightAccuracy()).' g')->icon(Heroicon::OutlinedScale);
        }

        $stats[] = Stat::make('Currency balance', number_format($balance[2], InvoiceMath::amountAccuracy()).' '.$balance[4])->icon(Heroicon::OutlinedBanknotes);

        $this->columns = count($stats);

        return $stats;
    }
}

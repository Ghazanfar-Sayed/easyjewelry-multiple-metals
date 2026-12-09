<?php

namespace App\Filament\Resources\Invoices\Support;

use App\Filament\Resources\Invoices\Widgets\PartyBalance;

/**
 * The party's balance (one card per metal + the currency) above an invoice, bill, credit note or
 * debit note form: the widget gets the party of the form on every render.
 */
trait ShowsPartyBalance
{
    /** What the widget calls the party while none is chosen: 'customer' or 'supplier'. */
    protected function partyBalanceRole(): string
    {
        return 'customer';
    }

    protected function getHeaderWidgets(): array
    {
        return [PartyBalance::class];
    }

    /** @return array<string, mixed> */
    public function getWidgetData(): array
    {
        return ['party' => (int) ($this->data['party'] ?? 0) ?: null, 'role' => $this->partyBalanceRole()];
    }
}

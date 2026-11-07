<?php

namespace App\Filament\Resources\Invoices\Support;

use App\Filament\Resources\Invoices\Widgets\PartyBalance;

/** The customer's balance above an invoice form: the widget gets the customer of the form on every render. */
trait ShowsPartyBalance
{
    protected function getHeaderWidgets(): array
    {
        return [PartyBalance::class];
    }

    /** @return array<string, mixed> */
    public function getWidgetData(): array
    {
        return ['party' => (int) ($this->data['party'] ?? 0) ?: null];
    }
}

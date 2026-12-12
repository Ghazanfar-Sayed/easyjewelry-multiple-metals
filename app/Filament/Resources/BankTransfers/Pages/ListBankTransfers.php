<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransfers\Actions\BankTransferActions;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use Filament\Resources\Pages\ListRecords;

class ListBankTransfers extends ListRecords
{
    protected static string $resource = BankTransferResource::class;

    /** The legacy card-header "Enter Transfer" button (entertransferbt.php), as a modal. */
    protected function getHeaderActions(): array
    {
        return [
            BankTransferActions::create(),
        ];
    }
}

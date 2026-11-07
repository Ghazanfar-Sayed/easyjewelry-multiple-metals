<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\TransactionMetals\Actions\TransactionMetalActions;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\ChoosesBranchBeforeCreate;
use App\Support\MetalTransactionKind;
use Filament\Resources\Pages\ListRecords;

class ListTransactionMetals extends ListRecords
{
    use ChoosesBranchBeforeCreate;

    protected static string $resource = TransactionMetalResource::class;

    /** The legacy card-header "Enter Transaction" button (entertransactionm.php), plus its P2P preset, as modals. */
    protected function getHeaderActions(): array
    {
        return [
            TransactionMetalActions::create(MetalTransactionKind::P2P),
            TransactionMetalActions::create(),
        ];
    }
}

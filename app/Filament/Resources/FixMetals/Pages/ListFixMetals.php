<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\Actions\FixMetalActions;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Support\ChoosesBranchBeforeCreate;
use Filament\Resources\Pages\ListRecords;

class ListFixMetals extends ListRecords
{
    use ChoosesBranchBeforeCreate;

    protected static string $resource = FixMetalResource::class;

    /** The legacy card-header "Fix Metal" button (fixmetal.php?branch=), as a modal. */
    protected function getHeaderActions(): array
    {
        return [
            FixMetalActions::create(),
        ];
    }
}

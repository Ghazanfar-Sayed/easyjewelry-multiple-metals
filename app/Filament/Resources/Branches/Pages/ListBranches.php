<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Filament\Resources\Branches\BranchResource;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListBranches extends ListRecords
{
    protected static string $resource = BranchResource::class;

    public function mount(): void
    {
        parent::mount();

        // Legacy includes/branchlimit.php silently deleted the extra branches; we warn instead.
        if (BranchResource::limitReached()) {
            Notification::make()
                ->warning()
                ->title('Branch limit reached')
                ->body('Your licence allows '.BranchResource::branchLimit().' branch(es). Delete a branch before adding another.')
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->disabled(fn () => BranchResource::limitReached())
                ->tooltip(fn () => BranchResource::limitReached()
                    ? 'Branch limit ('.BranchResource::branchLimit().') reached'
                    : null),
        ];
    }
}

<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/**
 * Create page of a transaction: without a branch it opens on the "Choose Branch" modal, and a card
 * reloads the page with ?branch= like the legacy modal, so the form starts from that branch. The
 * rest of the query string (?party=, ?barcode=, ?location=) survives.
 */
trait ChoosesBranchFirst
{
    /** The page's URL and query, kept from the page load: a Livewire call only knows its own URL. */
    #[Locked]
    public array $branchChoiceTarget = [];

    public function mountChoosesBranchFirst(): void
    {
        if (BranchChooser::needed(request()->query('branch'))) {
            $this->branchChoiceTarget = [request()->url(), Arr::except(request()->query(), ['branch', 'action'])];
            $this->defaultAction = BranchChooser::ACTION;
        }
    }

    public function chooseBranchAction(): Action
    {
        $resource = static::getResource();

        return BranchChooser::action()
            ->modalCancelAction(false)
            ->extraModalFooterActions([
                Action::make('leaveBranchChoice')
                    ->label('Cancel')
                    ->color('gray')
                    ->url($resource::canAccess() ? $resource::getUrl('index') : Filament::getUrl()),
            ]);
    }

    public function chooseBranch(int $branch): void
    {
        abort_unless(array_key_exists($branch, LegacyOptions::userBranches()), 403);

        [$url, $query] = $this->branchChoiceTarget;

        $this->redirect($url.'?'.http_build_query([...$query, 'branch' => $branch]));
    }
}

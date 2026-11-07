<?php

namespace App\Filament\Support;

use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * The "Choose Branch" modal of the panel (legacy modals/modalchoosebranch.php): a user who works on
 * every branch names one, as a card, before entering a transaction. A branch user never sees it.
 *
 * ChoosesBranchFirst opens it on a create page, ChoosesBranchBeforeCreate before a create modal.
 */
class BranchChooser
{
    public const ACTION = 'chooseBranch';

    /** True until the user has a branch: legacy opened the modal for branch 0 without a valid ?branch=. */
    public static function needed(mixed $branch): bool
    {
        return Legacy::branch() === 0 && ! array_key_exists((int) $branch, LegacyOptions::userBranches());
    }

    /** The modal cannot be dismissed like legacy's (backdrop: static); the page adds its way out. */
    public static function action(): Action
    {
        return Action::make(self::ACTION)
            ->modalHeading('Choose Branch')
            ->modalIcon(Heroicon::OutlinedBuildingStorefront)
            ->modalWidth('2xl')
            ->modalContent(fn () => view('filament.choose-branch', ['branches' => LegacyOptions::userBranches()]))
            ->modalSubmitAction(false)
            ->modalCloseButton(false)
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false);
    }
}

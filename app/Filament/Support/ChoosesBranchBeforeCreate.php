<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

/**
 * List page whose "create" actions are modals: the "Choose Branch" modal comes first, whichever way
 * the action was opened (header button or ?action=create), and a card goes on to the form with the
 * branch as an action argument for its mountUsing().
 */
trait ChoosesBranchBeforeCreate
{
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        if (in_array($name, ['create', 'createP2p'], true) && BranchChooser::needed($arguments['branch'] ?? null)) {
            // the other arguments (e.g. the "+ New" menu's preset type) go on to the form
            return parent::mountAction(BranchChooser::ACTION, ['next' => $name, 'carry' => $arguments]);
        }

        return parent::mountAction($name, $arguments, $context);
    }

    public function chooseBranchAction(): Action
    {
        return BranchChooser::action();
    }

    public function chooseBranch(int $branch): void
    {
        abort_unless(array_key_exists($branch, LegacyOptions::userBranches()), 403);

        $arguments = $this->getMountedAction()->getArguments();

        $this->replaceMountedAction($arguments['next'], ['branch' => $branch] + (array) ($arguments['carry'] ?? []));
    }
}

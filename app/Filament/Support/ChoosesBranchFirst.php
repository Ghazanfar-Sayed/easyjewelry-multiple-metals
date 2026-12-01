<?php

namespace App\Filament\Support;

use App\Support\DocumentMetal;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/**
 * Create page of a transaction: without a branch it opens on the "Choose Branch" modal, and a card
 * reloads the page with ?branch= like the legacy modal, so the form starts from that branch. The
 * rest of the query string (?party=, ?barcode=, ?location=) survives.
 *
 * NEW (one metal per document, App\Support\DocumentMetal): a page that overrides choosesMetal() to
 * return true turns the modal into a two-step wizard, "1 Branch · 2 Metal type". After a branch card,
 * a branch that trades several metals switches the same modal to metal cards (no reload); a metal card
 * reloads the page with ?branch=&metal=. A branch of one metal reloads straight away with it. A branch
 * user, or a page loaded with a valid ?branch= but no valid ?metal=, opens directly on the metal cards.
 * The page names its branch and metal through choiceBranch() / choiceMetal(); openMetalChoice() reopens
 * the metal cards from the form ("Change"). A page that does not opt in behaves exactly as before.
 */
trait ChoosesBranchFirst
{
    /** The page's URL and query, kept from the page load: a Livewire call only knows its own URL. */
    #[Locked]
    public array $branchChoiceTarget = [];

    /** Wizard step 2: the branch whose metal cards are shown; null = step 1 (the branch cards). */
    #[Locked]
    public ?int $metalChoiceBranch = null;

    /** Step 2 offers Back to the branch cards (only to a user who chose the branch in this modal or may choose one). */
    #[Locked]
    public bool $metalChoiceCanGoBack = false;

    /** The wizard was reopened from the form ("Change"): Cancel only closes it, the form stays as it is. */
    #[Locked]
    public bool $metalChoiceReopened = false;

    /** Opt in to the metal step (one metal per document). */
    public function choosesMetal(): bool
    {
        return false;
    }

    /** The branch of the page once loaded (the page's public $branch by default). */
    protected function choiceBranch(): ?int
    {
        $branch = property_exists($this, 'branch') ? $this->branch : null;

        return ($branch === null || $branch === '' || (int) $branch === 0) ? null : (int) $branch;
    }

    /** The metal the page was loaded with, if any (overridden by an opted-in page). */
    protected function choiceMetal(): ?int
    {
        return null;
    }

    public function mountChoosesBranchFirst(): void
    {
        $metal = $this->choosesMetal();
        $target = fn () => [request()->url(), Arr::except(request()->query(), $metal ? ['branch', 'action', 'metal'] : ['branch', 'action'])];

        if (BranchChooser::needed(request()->query('branch'))) {
            $this->branchChoiceTarget = $target();
            $this->defaultAction = BranchChooser::ACTION;

            return;
        }

        if (! $metal) {
            return;
        }

        // kept for "Change" too
        $this->branchChoiceTarget = $target();
        $branch = $this->choiceBranch();

        if ($branch !== null && DocumentMetal::needsChoosing($branch, request()->query('metal'))) {
            $this->metalChoiceBranch = $branch;
            $this->metalChoiceCanGoBack = false;
            $this->defaultAction = BranchChooser::ACTION;
        }
    }

    public function chooseBranchAction(): Action
    {
        $resource = static::getResource();

        $action = BranchChooser::action()
            ->modalCancelAction(false)
            ->extraModalFooterActions([
                Action::make('leaveBranchChoice')
                    ->label('Cancel')
                    ->color('gray')
                    ->visible(fn () => ! $this->metalChoiceReopened)
                    ->url($resource::canAccess() ? $resource::getUrl('index') : Filament::getUrl()),
            ]);

        if (! $this->choosesMetal()) {
            return $action;
        }

        return $action
            ->modalHeading(fn () => $this->metalChoiceBranch === null ? 'Choose Branch' : 'Choose Metal Type')
            ->modalIcon(fn () => $this->metalChoiceBranch === null ? Heroicon::OutlinedBuildingStorefront : Heroicon::OutlinedCube)
            // reopened from the form: Cancel closes the modal and keeps what was typed
            ->modalCancelAction(fn (Action $action) => $this->metalChoiceReopened ? $action : false)
            ->modalContent(fn () => $this->metalChoiceBranch === null
                ? view('filament.choose-branch', ['branches' => LegacyOptions::userBranches(), 'wizardStep' => 1])
                : view('filament.choose-metal', [
                    'metals' => DocumentMetal::choices($this->metalChoiceBranch),
                    'branchName' => fetchbranchname($this->metalChoiceBranch),
                    'current' => $this->metalChoiceReopened && $this->metalChoiceBranch === $this->choiceBranch() ? $this->choiceMetal() : null,
                    'canGoBack' => $this->metalChoiceCanGoBack,
                ]));
    }

    public function chooseBranch(int $branch): void
    {
        abort_unless(array_key_exists($branch, LegacyOptions::userBranches()), 403);

        if (! $this->choosesMetal()) {
            $this->redirectToChoice($branch);

            return;
        }

        $metals = DocumentMetal::choices($branch);

        if (count($metals) > 1) {
            // step 2 in the same modal
            $this->metalChoiceBranch = $branch;
            $this->metalChoiceCanGoBack = true;

            return;
        }

        $this->redirectToChoice($branch, $metals === [] ? null : (int) array_key_first($metals));
    }

    public function chooseMetal(int $metal): void
    {
        $branch = $this->metalChoiceBranch;

        abort_unless($this->choosesMetal() && $branch !== null && array_key_exists($metal, DocumentMetal::choices($branch)), 403);

        // "Change" and the same branch and metal again: nothing to reload
        if ($this->metalChoiceReopened && $branch === $this->choiceBranch() && $metal === $this->choiceMetal()) {
            $this->metalChoiceReopened = false;
            $this->metalChoiceBranch = null;
            $this->unmountAction();

            return;
        }

        $this->redirectToChoice($branch, $metal);
    }

    /** Step 2 → step 1. */
    public function backToBranchChoice(): void
    {
        abort_unless($this->choosesMetal() && $this->metalChoiceCanGoBack, 403);

        $this->metalChoiceBranch = null;
    }

    /**
     * Reopen the wizard on the metal cards of the page's branch ("Change" on the form). A user who may
     * choose the branch also gets Back to the branch cards; a pick reloads the page like the first time.
     */
    public function openMetalChoice(): void
    {
        abort_unless($this->choosesMetal() && $this->choiceBranch() !== null && $this->branchChoiceTarget !== [], 403);

        $this->metalChoiceBranch = $this->choiceBranch();
        $this->metalChoiceCanGoBack = Legacy::branch() === 0;
        $this->metalChoiceReopened = true;

        $this->replaceMountedAction(BranchChooser::ACTION);
    }

    protected function redirectToChoice(int $branch, ?int $metal = null): void
    {
        [$url, $query] = $this->branchChoiceTarget;

        $this->redirect($url.'?'.http_build_query([...$query, 'branch' => $branch] + ($metal !== null ? ['metal' => $metal] : [])));
    }
}

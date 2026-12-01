<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Exceptions\EditConflictException;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Support\GuardsEditConflict;
use App\Services\MetalRevaluationWriter as W;
use App\Support\EditGuard;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Reopening a DRAFT revaluation in its grid — the panel twin of the classic /metalrevaluation?id=
 * and /metalrevaluationnonbarcode?id= (Pages\MetalrevaluationController::index(),
 * Pages\MetalrevaluationnonbarcodeController::index()).
 *
 * Used by EditMetalRevaluation / EditNonBarcodeRevaluation, which extend the matching create page,
 * so the grid, the bulk tool and the save are the create page's own. Like the classic edit:
 * - the branch and the Load filter are the draft's and cannot be changed, and the grid is
 *   loaded on opening;
 * - a row starts from the draft's line: the new weights always, the new rate / amount only when
 *   the line overrode the making (making_overridden), so an untouched rate keeps following stock;
 * - Save re-stores the same document through MetalRevaluationWriter::saveDraft($existingId),
 *   which rewrites the lines, records "Edited" in the audit log and refuses a posted one;
 * - a POSTED revaluation is immutable (corrected by entering a new one): the page refuses it;
 * - the edit lock / token of App\Support\EditGuard ('metal_revaluation'), as <x-edit-guard> does.
 */
trait EditsRevaluationDraft
{
    use GuardsEditConflict;
    use InteractsWithRecord;

    /** @var array<int, object>|null the draft's lines of this page's kind, keyed like */
    protected ?array $draftLineCache = null;

    /** W::KIND_BARCODE or W::KIND_NONBARCODE: the kind of draft this page edits. */
    abstract protected static function draftKind(): int;

    /**
     * Classic edits a draft on the create grid (metal_revaluation.create); "edit" is the role
     * permission meant for it. Either one is enough.
     */
    public static function mayEdit(): bool
    {
        return MetalRevaluationResource::permits('edit') || MetalRevaluationResource::permits('create');
    }

    public function mount(int|string|null $record = null): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::mayEdit(), 403);

        $draft = $this->getRecord();
        $id = (int) $draft->getKey();

        validatepermission(Legacy::sessionBranch(), (int) $draft->branch);

        if ((int) $draft->status !== W::STATUS_DRAFT) {
            Notification::make()->warning()
                ->title('Already posted')
                ->body('A posted revaluation cannot be edited — it is corrected by entering a new one.')
                ->send();

            $this->redirect(ViewMetalRevaluation::getUrl(['record' => $id]), navigate: false);

            return;
        }

        // a non-barcoded draft opened on the barcode grid (or the other way round): its own grid
        if (MetalRevaluationResource::draftKind($id) !== static::draftKind()) {
            $this->redirect(MetalRevaluationResource::editUrl($id), navigate: false);

            return;
        }

        $this->branch = (int) $draft->branch;
        $this->karat = (string) $draft->filter_karat;
        $this->itemId = (int) $draft->filter_item_id;

        if (property_exists($this, 'location')) {
            $this->location = (int) $draft->filter_location;
        }

        $this->loaded = true;

        $this->form->fill([
            'date' => date('Y-m-d', strtotime((string) $draft->date)),
            'reference' => (string) $draft->reference,
            'description' => (string) $draft->description,
            'branch' => $this->branch,
            'karat' => $this->karat !== '' ? $this->karat : null,
            'itemId' => $this->itemId ?: null,
            'location' => (int) $draft->filter_location ?: null,
        ]);

        $this->fillRows();

        $this->editToken = EditGuard::token($this->editGuardDoc(), $id);
        $status = EditGuard::claim($this->editGuardDoc(), $id);
        $this->editLocked = $status['locked'];
        $this->editClaim = $status['claim'];
    }

    /** The draft's branch is set on opening: no "Choose Branch" modal here. */
    public function mountChoosesBranchFirst(): void {}

    /** Another user has the draft open: the form is read-only (GuardsEditConflict). */
    public function defaultForm(Schema $schema): Schema
    {
        return $schema->disabled(fn (): bool => $this->editLocked);
    }

    protected function editGuardDoc(): ?string
    {
        return 'metal_revaluation';
    }

    public function getTitle(): string|Htmlable
    {
        return static::$title.' — Draft #'.$this->getRecord()->getKey();
    }

    public function getBreadcrumb(): string
    {
        return 'Edit';
    }

    protected function mayWrite(): bool
    {
        return static::mayEdit();
    }

    protected function filtersLocked(): bool
    {
        return true;
    }

    /** The create page's actions, minus Load (the filter is the draft's) and the create links. */
    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (parent::getHeaderActions() as $action) {
            $name = $action->getName();

            if (in_array($name, ['load', 'barcoded'], true)) {
                continue;
            }

            if ($name === 'save') {
                $action->disabled(fn (): bool => $this->editLocked);
            }

            $actions[] = $action;
        }

        $actions[] = Action::make('back')
            ->label('Back to revaluation')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->url(fn () => ViewMetalRevaluation::getUrl(['record' => $this->getRecord()->getKey()]));

        return $actions;
    }

    /** The row starts from the draft's line exactly as the classic grid fills its inputs. */
    protected function initialRow(object $row): array
    {
        $line = $this->draftLines()[(int) $row->id] ?? null;
        $making = $line !== null && (int) $line->making_overridden === 1;

        $values = [
            'new_gweight' => $line !== null ? (string) $line->new_gweight : '',
            'new_gweighttag' => $line !== null ? (string) $line->new_gweighttag : '',
            'new_unitmaking' => $making ? (string) $line->new_unitmaking : '',
            'new_amount' => $making ? (string) $line->new_making : '',
        ];

        // only the columns this grid has (the non-barcoded one has no tag weight)
        return array_intersect_key($values, parent::initialRow($row));
    }

    /**
     * A barcoded line is keyed by its piece (item_details_id), a non-barcoded one by its item: the
     * document is single-branch, so the item alone names the aggregate.
     *
     * @return array<int, object>
     */
    protected function draftLines(): array
    {
        if ($this->draftLineCache !== null) {
            return $this->draftLineCache;
        }

        $lines = [];

        foreach (DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $this->getRecord()->getKey())->get() as $line) {
            if ((int) $line->barcodeable !== static::draftKind()) {
                continue;
            }

            $key = static::draftKind() === W::KIND_BARCODE ? (int) $line->item_details_id : (int) $line->item_id;
            $lines[$key] = $line;
        }

        return $this->draftLineCache = $lines;
    }

    /** Re-store this draft — refused when it was posted, or changed / opened by somebody else meanwhile. */
    protected function writeDraft(array $header, ?int $existingId = null): ?array
    {
        $id = (int) $this->getRecord()->getKey();
        $doc = $this->editGuardDoc();

        if ((int) DB::table('tbl_metal_revaluation')->where('id', $id)->value('status') === W::STATUS_POSTED) {
            Notification::make()->warning()
                ->title('Already posted')
                ->body('This revaluation was posted meanwhile and can no longer be edited. Nothing was saved.')
                ->persistent()
                ->send();

            return null;
        }

        try {
            EditGuard::guard($doc, $id, $this->editToken);
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();

            return null;
        }

        $result = parent::writeDraft($header, $id);

        if (($result['id'] ?? 0) > 0) {
            // the save leaves the page (to the view): give the claim back at once
            EditGuard::leave($doc, $id, null, $this->editClaim);
            $this->editClaim = null;
        }

        return $result;
    }
}

<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Exceptions\EditConflictException;
use App\Filament\Resources\MetalRevaluationAudits\MetalRevaluationAuditResource;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Models\MetalRevaluation;
use App\Services\MetalRevaluationWriter as W;
use App\Support\EditGuard;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only view of one metal revaluation, and the home of step 7 — "Approve & Post".
 *
 * A draft shows what *will* be written to stock; posting is the only action in this feature that
 * writes stock, needs the metal_revaluation.approve permission, and cannot be undone.
 */
class ViewMetalRevaluation extends ViewRecord
{
    protected static string $resource = MetalRevaluationResource::class;

    /** The draft as it was when this page opened (App\Support\EditGuard): a draft re-saved since then is not posted. */
    public ?string $editToken = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->editToken = EditGuard::token('metal_revaluation', $this->getRecord()->getKey());
    }

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewmetalrevaluation', 'viewmetalrevaluations']);
    }

    /** validatepermission($sessionbranch, $branch) of the classic page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        $record = $this->getRecord();

        return 'Revaluation #'.$record->getKey().' — '.($record->isPosted() ? 'Posted' : 'Draft');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('post')
                ->label('Approve & Post')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Approve and post this revaluation?')
                ->modalDescription('This writes the new weights and making amounts onto stock. It cannot be undone — a mistake is corrected by entering another revaluation.')
                ->modalSubmitActionLabel('Approve & Post')
                ->visible(fn (): bool => ! $this->getRecord()->isPosted()
                    && MetalRevaluationResource::permits('approve'))
                ->action('postRevaluation'),

            // a posted revaluation is immutable: it is corrected by entering a new one
            Action::make('edit')
                ->label('Edit')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->visible(fn (): bool => ! $this->getRecord()->isPosted() && EditMetalRevaluation::mayEdit())
                ->url(fn (): string => MetalRevaluationResource::editUrl($this->getRecord()->getKey())),

            DocumentViewActions::print(route('admin.print.metal-revaluation', ['id' => $this->getRecord()->getKey()])),

            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => MetalRevaluationAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** Step 7 — the authorised apply-to-stock step. */
    public function postRevaluation(): void
    {
        abort_unless(MetalRevaluationResource::permits('approve'), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);

        try {
            EditGuard::guard('metal_revaluation', $this->getRecord()->getKey(), $this->editToken);
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();

            return;
        }

        $result = W::post((int) $this->getRecord()->getKey(), Legacy::userId());

        if ($result['status'] === 'already_posted') {
            Notification::make()->warning()
                ->title('Already posted')
                ->body('This revaluation has already been applied to stock.')
                ->send();

            return;
        }

        $body = $result['posted'].' '.($result['posted'] === 1 ? 'row was' : 'rows were').' applied to stock.';

        if ($result['skipped'] !== []) {
            $body .= ' '.count($result['skipped']).' piece(s) were sold, on layaway or listed on Shopify'
                .' since this draft was created and were not revalued.';
        }

        if ($result['stale'] !== []) {
            $body .= ' '.count($result['stale']).' piece(s) were re-weighed by somebody else since this'
                .' draft was created and were left alone.';
        }

        $clean = $result['skipped'] === [] && $result['stale'] === [];

        Notification::make()
            ->status($clean ? 'success' : 'warning')
            ->title('Revaluation posted')
            ->body($body)
            ->persistent()
            ->send();

        $this->refreshFormData([]);
        $this->redirect(static::getUrl(['record' => $this->getRecord()->getKey()]), navigate: false);
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        $weightAccuracy = W::weightAccuracy();
        $amountAccuracy = W::amountAccuracy();

        $signed = fn (float $v, int $acc) => ($v > 0 ? '+' : '').number_format($v, $acc);

        return DB::table('tbl_metal_revaluation_details')
            ->where('revaluation_id', $this->getRecord()->getKey())
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'item' => (int) $row->item_details_id > 0 ? (string) $row->barcode : '*non-barcode*',
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weightAccuracy),
                'old_gweight' => DocumentViewActions::weight($row->old_gweight),
                'new_gweight' => DocumentViewActions::weight($row->new_gweight),
                'weight_difference' => $signed((float) $row->weight_difference, $weightAccuracy).' g',
                'old_making' => DocumentViewActions::money($row->old_making),
                'new_making' => DocumentViewActions::money($row->new_making),
                'amount_difference' => $signed((float) $row->amount_difference, $amountAccuracy),
                'reason' => (string) $row->reason,
            ])
            ->all();
    }

    public function infolist(Schema $schema): Schema
    {
        $weightAccuracy = W::weightAccuracy();
        $amountAccuracy = W::amountAccuracy();

        $signed = fn (float $v, int $acc) => ($v > 0 ? '+' : '').number_format($v, $acc);
        $colour = fn (float $v) => $v < 0 ? 'danger' : ($v > 0 ? 'info' : 'gray');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Revaluation')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Revaluation #')->weight('bold'),

                        TextEntry::make('reference')->label('Reference')->placeholder('-'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('status')->label('Status')->badge()
                            ->state(fn (MetalRevaluation $record) => $record->isPosted() ? 'Posted' : 'Draft')
                            ->color(fn (MetalRevaluation $record) => $record->isPosted() ? 'success' : 'warning'),

                        TextEntry::make('description')->label('Description')->placeholder('-')->columnSpanFull(),

                        TextEntry::make('draft_note')->hiddenLabel()->columnSpanFull()
                            ->visible(fn (MetalRevaluation $record) => ! $record->isPosted())
                            ->state('This is a draft — stock has not changed yet. The figures below are what will be written when it is approved and posted. Pieces sold, put on layaway or re-weighed by somebody else in the meantime are skipped at that point and reported.')
                            ->color('warning'),
                    ]),

                Section::make('Items')
                    ->description('What changed, and by how much.')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No items.')
                            ->table([
                                TableColumn::make('Item'),
                                TableColumn::make('Description'),
                                TableColumn::make('Purity')->alignment(Alignment::End),
                                TableColumn::make('G.Weight')->alignment(Alignment::End),
                                TableColumn::make('New G.Weight')->alignment(Alignment::End),
                                TableColumn::make('Weight diff.')->alignment(Alignment::End),
                                TableColumn::make('Making')->alignment(Alignment::End),
                                TableColumn::make('New Making')->alignment(Alignment::End),
                                TableColumn::make('Amount diff.')->alignment(Alignment::End),
                                TableColumn::make('Reason'),
                            ])
                            ->schema([
                                TextEntry::make('item')->hiddenLabel()->weight('bold'),
                                TextEntry::make('description')->hiddenLabel(),
                                TextEntry::make('purity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('old_gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('new_gweight')->hiddenLabel()->alignEnd()->weight('bold'),
                                TextEntry::make('weight_difference')->hiddenLabel()->alignEnd(),
                                TextEntry::make('old_making')->hiddenLabel()->alignEnd(),
                                TextEntry::make('new_making')->hiddenLabel()->alignEnd()->weight('bold'),
                                TextEntry::make('amount_difference')->hiddenLabel()->alignEnd(),
                                TextEntry::make('reason')->hiddenLabel()->placeholder('-'),
                            ]),
                    ]),

                Section::make('Summary')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('line_count')->label('Rows changed')->weight('bold'),

                        TextEntry::make('old_gweight')->label('Old Gross Weight')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::weight($record->old_gweight)),
                        TextEntry::make('new_gweight')->label('New Gross Weight')->weight('bold')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::weight($record->new_gweight)),

                        TextEntry::make('old_pweight')->label('Old Pure Weight')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::weight($record->old_pweight)),
                        TextEntry::make('new_pweight')->label('New Pure Weight')->weight('bold')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::weight($record->new_pweight)),

                        TextEntry::make('weight_difference')->label('Weight difference')->badge()->size('lg')
                            ->state(fn (MetalRevaluation $record) => $signed((float) $record->weight_difference, $weightAccuracy).' g')
                            ->color(fn (MetalRevaluation $record) => $colour((float) $record->weight_difference)),

                        TextEntry::make('old_making')->label('Old Making')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::money($record->old_making)),
                        TextEntry::make('new_making')->label('New Making')->weight('bold')
                            ->state(fn (MetalRevaluation $record) => DocumentViewActions::money($record->new_making)),

                        TextEntry::make('amount_difference')->label('Amount difference')->badge()->size('lg')
                            ->state(fn (MetalRevaluation $record) => $signed((float) $record->amount_difference, $amountAccuracy))
                            ->color(fn (MetalRevaluation $record) => $colour((float) $record->amount_difference)),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Entered by')
                            ->state(fn (MetalRevaluation $record) => fetchusername($record->creator)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (MetalRevaluation $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('posted_by')->label('Posted by')
                            ->state(fn (MetalRevaluation $record) => (int) $record->posted_by > 0 ? fetchusername($record->posted_by) : '-'),
                        TextEntry::make('posted_at')->label('Posted')
                            ->state(fn (MetalRevaluation $record) => LegacyList::fmtDate($record->posted_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('loaded_with')->label('Grid loaded with')->columnSpanFull()
                            ->state(fn (MetalRevaluation $record) => $this->filterText($record)),
                    ]),
            ]);
    }

    /** What slice of stock the grid was loaded with, so a reader knows what was looked at. */
    protected function filterText(MetalRevaluation $record): string
    {
        $parts = [];

        if (trim((string) $record->filter_karat) !== '') {
            $parts[] = 'Karat '.$record->filter_karat;
        }

        if ((int) $record->filter_item_id > 0) {
            $code = DB::table('tbl_item')->where('id', $record->filter_item_id)->value('item_code');
            $parts[] = 'Item '.($code ?: '#'.(int) $record->filter_item_id);
        }

        if ((int) $record->filter_location > 0) {
            $code = DB::table('tbl_location')->where('id', $record->filter_location)->value('code');
            $parts[] = 'Location '.($code ?: '#'.(int) $record->filter_location);
        }

        return $parts === [] ? 'All stock in the branch' : implode(', ', $parts);
    }
}

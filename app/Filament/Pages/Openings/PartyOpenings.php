<?php

namespace App\Filament\Pages\Openings;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\PartyOpeningAudits\PartyOpeningAuditResource;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for partyopenings.php (PartyopeningsController) —
 * "Openings > Party Openings": the opening balances of every party of the visible
 * branch(es).
 *
 * Legacy rules reproduced 1:1:
 *  - parties are branch-scoped with the session sentinel, no other filter;
 *  - a party that was never edited (opening_editor = 0) shows "-" for editor and
 *    edit date and 0 for both balances, whatever the columns actually hold;
 *  - metal_opening_creditdebit / currency_opening_creditdebit: 1 = Debit,
 *    anything else = Credit;
 *  - both balances are printed with cfg('amount_accuracy') — the legacy page used
 *    the amount accuracy for the metal balance too;
 *  - the currency balance carries the party currency abbreviation, the metal one "g".
 *
 * The legacy "Edit" button opened modals/modaleditpartyopening.php; the opening
 * fields live on the party record, so the button now opens the party edit page.
 */
class PartyOpenings extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Party Openings';

    protected static ?string $title = 'Party Openings';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'party-openings';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('partyopenings');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    /** The legacy page had no filter bar; a name search keeps the long list usable. */
    protected function filterComponents(): array
    {
        return [
            TextInput::make('search')
                ->label('Party name contains')
                ->placeholder('All parties'),
        ];
    }

    /**
     * PartyopeningsController::index().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $search = null): array
    {
        $amountAccuracy = self::amountAccuracy();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())
            ->when(filled($search), fn ($q) => $q->where('party_name', 'like', '%'.$search.'%'))
            ->get();

        $rows = [];
        $metals = Metal::options();

        foreach ($parties as $party) {
            if ((int) $party->opening_editor === 0) {
                $opening_editor = '-';
                $opening_edit_date = '-';
                $metal_opening_balance = 0;
                $currency_opening_balance = 0;
            } else {
                $opening_editor = (string) fetchusername($party->opening_editor);
                $opening_edit_date = date('d/M/Y', strtotime((string) $party->opening_edit_date));
                $metal_opening_balance = $party->metal_opening_balance;
                $currency_opening_balance = $party->currency_opening_balance;
            }

            $rows[] = [
                '_id' => (int) $party->id,
                'id' => (int) $party->id,
                'party' => (string) fetchpartyname($party->id),
                'branch' => self::bold(e((string) fetchbranchname($party->branch))),
                'edit_date' => $opening_edit_date,
                'editor' => $opening_editor,
                'currency_balance' => number_format((float) $currency_opening_balance, $amountAccuracy)
                    .' <b>'.e((string) fetchcurrencyabb($party->currency)).'</b>',
                'currency_type' => ((int) $party->currency_opening_creditdebit === 1) ? 'Debit' : 'Credit',
                // legacy: the metal balance is printed with the amount accuracy, not the weight one
                'metal_balance' => number_format((float) $metal_opening_balance, $amountAccuracy).' <b>g</b>'
                    // which Trial Balance sheet the opening is on
                    // (an item category's name, typed by a user: escaped)
                    .((float) $metal_opening_balance != 0 ? ' '.e(Metal::label($party->metal_opening_metal_type_id ?? null, $metals)) : ''),
                'metal_type' => ((int) $party->metal_opening_creditdebit === 1) ? 'Debit' : 'Credit',
                'from' => (int) $party->opening_from_party !== 0 ? Party::nameOf($party->opening_from_party) : '-',
            ];
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray(
                self::build(is_string($this->filter('search')) ? $this->filter('search') : null),
                $page,
                $recordsPerPage,
            ))
            // the legacy page listed every row (DataTables paging: false); the list can run
            // into thousands of rows, so Filament paginates with an "all" option instead
            ->paginated([25, 50, 100, 'all'])
            // ?print=1 (the Print action's no-JavaScript target) prints the whole list,
            // like the legacy DataTables print button did
            ->defaultPaginationPageOption(fn () => request()->boolean('print') ? 'all' : 50)
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->weight('bold'),
                TextColumn::make('party')->label('Party Name')->wrap(),
                self::cell('branch', 'Branch'),
                TextColumn::make('edit_date')->label('Edit Date')->weight('bold')->color('danger'),
                TextColumn::make('editor')->label('Editor'),
                self::cell('currency_balance', 'Currency Opening Balance')->alignEnd(),
                TextColumn::make('currency_type')->label('Type')->badge()
                    ->color(fn (array $record): string => $record['currency_type'] === 'Debit' ? 'danger' : 'success'),
                self::cell('metal_balance', 'Metal Opening Balance')->alignEnd(),
                TextColumn::make('metal_type')->label('Type')->badge()
                    ->color(fn (array $record): string => $record['metal_type'] === 'Debit' ? 'danger' : 'success'),
                TextColumn::make('from')->label('From')->wrap(),
            ])
            ->recordActions([
                Action::make('log')
                    ->label('Log')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (array $record): string => PartyOpeningAuditResource::urlForDocument((int) $record['_id']))
                    ->visible(Legacy::role() === 1),
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record): string => array_key_exists('edit', PartyResource::getPages())
                        ? PartyResource::getUrl('edit', ['record' => $record['_id']])
                        : url('/viewparties')),
            ]);
    }
}

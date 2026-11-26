<?php

namespace App\Filament\Resources\Openings\Tables;

use App\Filament\Resources\OpeningAudits\OpeningAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ExchangeMath;
use App\Models\Opening;
use App\Models\Party;
use App\Services\Deletion\LegacyDeleter;
use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use App\Support\OpeningPricing;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\HtmlString;

/**
 * "Openings > View Openings" (legacy viewopeningsm.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest date / id first;
 *  - totals of quantity, gross, pure weight and making in the footer;
 *  - barcoding status badge + eye link (checkbarcodingstatusbyinid(4, id));
 *  - Edit / Delete disabled once created barcodes are sold / on layaway / on Shopify
 *    (validateeditanddeletein(4, id));
 *  - delete = ajaxdelete type 14.
 * The per-karat totals table is the OpeningKaratTotals footer widget.
 *
 * Added with the metal types (App\Support\MetalDocumentSplit), for a branch that trades more than one
 * metal only: a Metal column (an opening holding several metals shows each with its gross weight, and
 * its weight columns per metal), a Metal filter (openings holding that metal, their quantity, weights
 * and making that metal's part only) and the footer totals per metal.
 */
class OpeningsTable
{
    public const IN_TYPE = ExchangeMath::OPENING_IN_TYPE;

    public const LOCKED_REASON = 'This opening holds the stock brought in at the fresh start, so it is locked. Correct a piece on the barcode pages.';

    public static function locked(Opening $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    /** A locked opening whose pieces an administrator may correct (OpeningPieceEditor): Edit stays open. */
    public static function piecesEditable(Opening $record): bool
    {
        return (bool) $record->locked && OpeningPieceEditor::allowed((int) $record->id);
    }

    /** Edit is disabled: locked, unless an administrator may correct its pieces. */
    public static function editLocked(Opening $record): bool
    {
        return self::locked($record) && ! self::piecesEditable($record);
    }

    /** Why edit and delete are disabled, null while they are not. */
    public static function lockedTip(Opening $record): ?string
    {
        return match (true) {
            (bool) $record->locked => self::LOCKED_REASON,
            self::locked($record) => 'Opened items have been sold, put on layaway or listed on Shopify',
            default => null,
        };
    }

    public const SPLIT_COLUMNS = ['quantity', 'gweight', 'pweight', 'totalmaking'];

    /** The metal the Metal filter is set to (null = every metal, or a branch trading one metal). */
    public static function filteredMetal(mixed $livewire): ?int
    {
        $branch = Legacy::sessionBranch();

        if (! MetalDocumentSplit::shown($branch) || ! method_exists($livewire, 'getTableFilterState')) {
            return null;
        }

        return MetalDocumentSplit::pick($livewire->getTableFilterState('metal')['value'] ?? null, $branch);
    }

    /**
     * A column of an opening as shown: the metal filter's part, each metal of a mixed opening, or
     * the stored header total (null: show the header value as before).
     */
    private static function splitCell(array $metals, ?int $metal, string $column, int $accuracy, string $unit): ?HtmlString
    {
        if ($metal !== null) {
            return LegacyList::amount((float) ($metals[$metal][$column] ?? 0), $accuracy, $unit);
        }

        if (count($metals) > 1 && $column !== 'totalmaking' && $column !== 'quantity') {
            return new HtmlString(e(MetalDocumentSplit::format($metals, $column, $accuracy, $unit)));
        }

        return null;
    }

    /** The footer per metal: one "Metal value unit" per metal of the openings the table shows. */
    private static function splitSummary(string $column, int $accuracy, string $unit): Summarizer
    {
        return Summarizer::make()->label('')
            ->using(function (QueryBuilder $query, $livewire) use ($column, $accuracy, $unit) {
                $ids = (clone $query)->reorder()->pluck('id');
                $totals = MetalDocumentSplit::totals(
                    MetalDocumentSplit::sums('tbl_opening_details', 'opening_id', self::SPLIT_COLUMNS, $ids),
                    self::filteredMetal($livewire),
                );

                return new HtmlString(implode('<br>', array_map(
                    fn (int $metal) => e(Metal::label($metal)).' '.LegacyList::amount($totals[$metal][$column] ?? 0, $accuracy, $unit)->toHtml(),
                    array_keys($totals),
                )));
            });
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $lockedTip = fn (Opening $record) => self::lockedTip($record);
        $currency = (string) fetchcurrencyabb(1);

        $showMetals = MetalDocumentSplit::shown(Legacy::sessionBranch());
        // each opening's lines per metal, read once per row and render
        $memo = [];
        $split = function (Opening $record) use (&$memo): array {
            return $memo[$record->id] ??= MetalDocumentSplit::sums('tbl_opening_details', 'opening_id', self::SPLIT_COLUMNS, [(int) $record->id])[(int) $record->id] ?? [];
        };
        $cell = fn (string $column, int $accuracy, string $unit) => function ($state, Opening $record, $livewire) use ($split, $showMetals, $column, $accuracy, $unit) {
            $shown = $showMetals ? self::splitCell($split($record), self::filteredMetal($livewire), $column, $accuracy, $unit) : null;

            return $shown ?? LegacyList::amount($state, $accuracy, $unit);
        };

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Opening ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('from_party')->label('From')
                    ->state(fn (Opening $record) => Party::nameOf($record->from_party)),
                // Fix / Unfix and Hedge (App\Support\OpeningPricing), as the bill list shows them
                TextColumn::make('openingtype')->label('Type')->badge()
                    ->state(fn (Opening $record) => OpeningPricing::TYPES[OpeningPricing::type($record->openingtype)])
                    ->color(fn (Opening $record) => OpeningPricing::isFix($record) ? 'success' : 'gray'),
                TextColumn::make('openinghedgetype')->label('Hedge')
                    ->state(fn (Opening $record) => OpeningPricing::HEDGES[OpeningPricing::hedge($record->openingtype, $record->openinghedgetype)])
                    ->color(fn (Opening $record) => OpeningPricing::isHedged($record) ? 'warning' : null),
                // the metals of the opening's lines; several: each with its gross weight
                TextColumn::make('metal')->label('Metal')
                    ->visible($showMetals)
                    ->state(function (Opening $record, $livewire) use ($split, $weightAccuracy) {
                        if (($metal = self::filteredMetal($livewire)) !== null) {
                            return Metal::label($metal);
                        }
                        $metals = $split($record);

                        return count($metals) > 1 ? MetalDocumentSplit::format($metals, 'gweight', $weightAccuracy) : MetalDocumentSplit::names($metals);
                    }),
                LegacyList::quantityColumn('totalquantity', 'Total Quantity')
                    ->formatStateUsing(function ($state, Opening $record, $livewire) use ($split, $showMetals) {
                        $metal = $showMetals ? self::filteredMetal($livewire) : null;

                        return new HtmlString(e((string) ($metal !== null ? (float) ($split($record)[$metal]['quantity'] ?? 0) : $state)).' <b>Pc(s)</b>');
                    })
                    ->summarize($showMetals
                        ? self::splitSummary('quantity', 0, 'PC(s)')
                        : Sum::make()->label('')->formatStateUsing(fn ($state) => new HtmlString((int) $state.' <b>PC(s)</b>'))),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight')
                    ->formatStateUsing($cell('gweight', $weightAccuracy, 'g'))
                    ->summarize($showMetals
                        ? self::splitSummary('gweight', $weightAccuracy, 'g')
                        : Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $weightAccuracy, 'g'))),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight')
                    ->formatStateUsing($cell('pweight', $weightAccuracy, 'g'))
                    ->summarize($showMetals
                        ? self::splitSummary('pweight', $weightAccuracy, 'g')
                        : Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $weightAccuracy, 'g'))),
                TextColumn::make('totalmaking')->label('Total Making')->sortable()->html()
                    ->formatStateUsing($cell('totalmaking', $amountAccuracy, $currency))
                    ->summarize($showMetals
                        ? self::splitSummary('totalmaking', $amountAccuracy, $currency)
                        : Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, fetchcurrencyabb(1)))),
                // the metal at the opening's rate: owed in money on a Fix opening, the fixings' amount on a hedged one
                TextColumn::make('totalmetalvalue')->label('Metal Value')->sortable()->html()
                    ->formatStateUsing(fn ($state, Opening $record) => OpeningPricing::priced($record->openingtype, $record->openinghedgetype)
                        ? LegacyList::amount($state, $amountAccuracy, $currency) : new HtmlString('—'))
                    ->toggleable(),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                // the openings holding a line of that metal (only the metals the branch trades)
                SelectFilter::make('metal')
                    ->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->visible($showMetals)
                    ->query(function (Builder $query, array $data) {
                        if (($metal = MetalDocumentSplit::pick($data['value'] ?? null, Legacy::sessionBranch())) !== null) {
                            $query->whereIn('tbl_opening.id', MetalDocumentSplit::documentsWith('tbl_opening_details', 'opening_id', $metal));
                        }
                    }),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Opening $record) => OpeningAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->disabled(fn (Opening $record) => self::editLocked($record))
                    ->tooltip(fn (Opening $record) => self::piecesEditable($record) ? 'Correct the pieces that are still in stock' : self::lockedTip($record)),
                LegacyList::deleteAction(LegacyDeleter::OPENING, 'opening')
                    ->disabled(fn (Opening $record) => self::locked($record))
                    ->tooltip($lockedTip),
            ]);
    }
}

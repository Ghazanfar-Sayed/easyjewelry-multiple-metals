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
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $lockedTip = fn (Opening $record) => self::lockedTip($record);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Opening ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('from_party')->label('From')
                    ->state(fn (Opening $record) => Party::nameOf($record->from_party)),
                LegacyList::quantityColumn('totalquantity', 'Total Quantity')
                    ->summarize(Sum::make()->label('')->formatStateUsing(fn ($state) => new HtmlString((int) $state.' <b>PC(s)</b>'))),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight')
                    ->summarize(Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $weightAccuracy, 'g'))),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight')
                    ->summarize(Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $weightAccuracy, 'g'))),
                TextColumn::make('totalmaking')->label('Total Making')->sortable()->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, fetchcurrencyabb(1)))
                    ->summarize(Sum::make()->label('')->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, fetchcurrencyabb(1)))),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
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

<?php

namespace App\Filament\Resources\TransferMetals\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Filament\Resources\TransferMetalAudits\TransferMetalAuditResource;
use App\Filament\Support\LegacyActions;
use App\Models\TransferMetal;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Metal Transfers > View Transfers" (legacy viewtransfersmt.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by from_branch (sessionbranchfortbltm);
 *  - barcode column: the transferred barcode for type 1, "-" for non-barcode (type 2);
 *  - Delete (ajaxdelete 12) disabled for a barcode transfer once the copy created in
 *    the destination branch has been consumed (available = 1, in_type 5).
 *
 * Added with the metal types, for a branch that trades more than one metal only: a Metal column (the
 * transferred item's metal) and a Metal filter (the metals the branch trades, Metal::whereItemMetal()).
 */
class TransferMetalsTable
{
    public static function item(TransferMetal $transfer): ?object
    {
        static $cache = [];

        if (! array_key_exists($transfer->item_id, $cache)) {
            $cache[$transfer->item_id] = DB::table('tbl_item')->where('id', (int) $transfer->item_id)->first();
        }

        return $cache[$transfer->item_id];
    }

    public static function barcode(TransferMetal $transfer): string
    {
        if ((int) $transfer->type === 2) {
            return '-';
        }

        return (string) (DB::table('tbl_item_barcode')->where('id', (int) $transfer->item_details_id)->value('barcode') ?? '');
    }

    public static function locked(TransferMetal $transfer): bool
    {
        if ((int) $transfer->type !== 1) {
            return false;
        }

        return DB::table('tbl_item_barcode')
            ->where('available', 1)->where('in_type', 5)->where('in_ref_id', $transfer->id)->exists();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'from_branch', Legacy::sessionBranchForTblTm()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Transfer ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('item_code')->label('Item Code')->weight('bold')
                    ->state(fn (TransferMetal $record) => (string) (self::item($record)->item_code ?? '')),
                TextColumn::make('description')->label('Description')->wrap()
                    ->state(fn (TransferMetal $record) => (string) (self::item($record)->description ?? '')),
                TextColumn::make('metal')->label('Metal')
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch()))
                    ->state(fn (TransferMetal $record) => Metal::label(self::item($record)->metal_type_id ?? null)),
                TextColumn::make('barcode')->label('Barcode')
                    ->state(fn (TransferMetal $record) => self::barcode($record)),
                TextColumn::make('quantity')->label('Quantity')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Pc(s)</b>')),
                LegacyList::weightColumn('gweight', 'G.Weight'),
                LegacyList::weightColumn('pweight', 'P.Weight'),
                LegacyList::branchColumn('from_branch', 'From'),
                LegacyList::branchColumn('to_branch', 'To'),
                LegacyList::userColumn('creator', 'Creator'),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
                SelectFilter::make('type')->label('Type')->options([1 => 'Barcode', 2 => 'Non-barcode']),
                SelectFilter::make('to_branch')->label('To')->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all()),
                // the transfers of that metal's items (only the metals the branch trades)
                SelectFilter::make('metal')
                    ->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch()))
                    ->query(function (Builder $query, array $data) {
                        if (($metal = MetalDocumentSplit::pick($data['value'] ?? null, Legacy::sessionBranch())) !== null) {
                            Metal::whereItemMetal($query->getQuery(), $metal, 'tbl_transfer_metal.item_id');
                        }
                    }),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (TransferMetal $record) => TransferMetalAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyActions::deleteAction(LegacyDeleter::TRANSFER_METAL, 'transfer')
                    ->disabled(fn (TransferMetal $record) => self::locked($record))
                    ->tooltip(fn (TransferMetal $record) => self::locked($record) ? 'The transferred item has already been used and cannot be deleted' : null),
            ]);
    }
}

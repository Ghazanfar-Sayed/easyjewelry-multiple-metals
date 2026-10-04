<?php

namespace App\Filament\Resources\Bills\Tables;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\Bill;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Metal Purchases > View Bills" (legacy viewbills.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by creator (role 1 sees everyone) and by branch;
 *  - Delete disabled once barcodes of the bill are sold / on layaway / on Shopify
 *    (validateeditanddeletein(1, id));
 *  - the plain "Edit" button was always disabled in the legacy list (the retail edit re-creates every
 *    barcode); it now opens EditBill and is disabled once pieces are sold — "Edit Wholesale" opens
 *    EditBillWholesale, which keeps sold pieces like the legacy page did;
 *  - grand totals (qty / weights / making / total) as table summaries;
 *  - delete = ajaxdelete type 16.
 */
class BillsTable
{
    public const IN_TYPE = 1;

    public static function locked(Bill $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');

        return $table
            ->modifyQueryUsing(function (Builder $query) {
                branch_scope($query, 'creator', Legacy::sessionRoleForCreator());
                branch_scope($query, 'branch', Legacy::sessionBranch());
            })
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('billtype'),
                TextColumn::make('id')->label('Bill ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('billrefnumber')->label('Bill Ref')->searchable(),
                LegacyList::partyColumn(),
                LegacyList::quantityColumn()
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: 0)),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight')
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $weightAccuracy)),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight')
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $weightAccuracy)),
                LegacyList::moneyColumn('totalmaking', 'Total Making')
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $amountAccuracy)),
                LegacyList::moneyColumn('total', 'Total Amount')
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $amountAccuracy)),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('purchaser', 'Purchaser', bold: true),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
                LegacyList::attachmentColumn('bills'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('billtype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Bill $record) => \App\Filament\Resources\BillAudits\BillAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (Bill $record) => url('/admin/print/bill/'.$record->id)),
                ViewAction::make()->color('info'),
                LegacyList::editLink(fn (Bill $record) => BillResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn () => LegacyAccess::allows('editbill'))
                    ->disabled(fn (Bill $record) => self::locked($record))
                    ->tooltip(fn (Bill $record) => self::locked($record) ? 'Items of this bill have been sold, put on layaway or listed on Shopify - use Edit Wholesale' : null),
                LegacyList::link('view_wholesale', 'View Wholesale', fn (Bill $record) => BillResource::getUrl('view-wholesale', ['record' => $record]), 'info', Heroicon::OutlinedEye),
                LegacyList::link('edit_wholesale', 'Edit Wholesale', fn (Bill $record) => BillResource::getUrl('edit-wholesale', ['record' => $record]), 'warning', Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => LegacyAccess::allows('editbillwholesale')),
                LegacyList::deleteAction(LegacyDeleter::BILL, 'bill')
                    ->disabled(fn (Bill $record) => self::locked($record))
                    ->tooltip(fn (Bill $record) => self::locked($record) ? 'Items of this bill have been sold, put on layaway or listed on Shopify' : null),
            ]);
    }
}

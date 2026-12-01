<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Models\Order;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Orders > View Orders" (legacy vieworders.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest date first;
 *  - Details rendered as stored HTML (legacy printed it unescaped);
 *  - inline Status select = ajax/ajaxsetorderstatus.php
 *    (update tbl_order set status = ? where id = ?);
 *  - the legacy list only had Edit (no view page), so there is a single Edit action
 *    (now the Filament EditOrder page, replacing editorder.php), plus the attachments
 *    (DocumentViewActions::attachments(), same folders as the classic modal);
 *  - delete = ajaxdelete type 23.
 */
class OrdersTable
{
    public const STATUSES = [0 => 'Received', 1 => 'Require Further Details', 2 => 'In Process', 3 => 'Shipped', 4 => 'Ready'];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Order ID')->sortable()->searchable()->weight('bold'),
                LegacyList::partyColumn('party', 'Party'),
                TextColumn::make('details')->label('Details')->html()->wrap()->searchable()
                    ->formatStateUsing(fn ($state) => new HtmlString((string) $state)),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                SelectColumn::make('status')->label('Status')
                    ->options(self::STATUSES)
                    ->selectablePlaceholder(false)
                    // ajax/ajaxsetorderstatus.php
                    ->updateStateUsing(function (Order $record, $state) {
                        DB::table('tbl_order')->where('id', (int) $record->id)->update(['status' => (int) $state]);
                        Notification::make()->success()->title('Order status updated')->send();

                        return (int) $state;
                    }),
                LegacyList::attachmentColumn('orders'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('status')->label('Status')->options(self::STATUSES),
            ])
            ->recordActions([
                EditAction::make()->color('warning'),
                // the legacy paper-clip button (modals/modalattachment.php, type 1, attachments/orders/<id>)
                DocumentViewActions::attachments(1),
                LegacyList::deleteAction(LegacyDeleter::ORDER, 'order'),
            ]);
    }
}

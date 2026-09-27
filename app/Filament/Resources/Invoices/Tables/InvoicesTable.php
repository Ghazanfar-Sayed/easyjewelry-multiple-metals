<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Models\Invoice;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Sales > View Invoices" (legacy viewinvoices.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch and by salesman (role 1 sees everyone);
 *  - Edit / Delete disabled for role 2 (salesman);
 *  - Print disabled for tax-free invoices (invoicetax = 2);
 *  - Log link only for role 1;
 *  - delete = ajaxdelete type 9 (+ invoice audit "Deleted").
 */
class InvoicesTable
{
    /** Legacy: select * from tbl_invoice_details where invoice_id = ? group by item_id */
    public static function items(Invoice $invoice): string
    {
        $items = [];
        foreach (DB::select('select * from tbl_invoice_details where invoice_id = ? group by item_id', [$invoice->id]) as $d) {
            $items[] = (string) $d->description;
        }

        return implode(', ', $items);
    }

    public static function configure(Table $table): Table
    {
        $role = Legacy::role();
        $editDisabled = fn () => Legacy::role() === 2;

        return $table
            ->modifyQueryUsing(function (Builder $query) {
                branch_scope($query, 'branch', Legacy::sessionBranch());
                branch_scope($query, 'salesman', Legacy::sessionRoleForSalesman());
            })
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('invoicetype'),
                TextColumn::make('invoicehedgetype')->label('Hedge')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Hedge' : 'W/O Hedge')
                    ->color(fn ($state) => (int) $state === 1 ? 'info' : 'gray'),
                TextColumn::make('invoicetax')->label('Tax')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Tax-Free' : 'Tax')
                    ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                TextColumn::make('id')->label('Invoice ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('invoicerefnumber')->label('Invoice Ref')->searchable(),
                LegacyList::partyColumn(),
                TextColumn::make('items')->label('Items')->wrap()
                    ->state(fn (Invoice $record) => self::items($record)),
                LegacyList::quantityColumn(),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight'),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight'),
                LegacyList::moneyColumn('totalmaking', 'Total Making'),
                LegacyList::moneyColumn('total', 'Total Amount'),
                TextColumn::make('paid')->label('Paid')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Paid' : 'Unpaid')
                    ->color(fn ($state) => (int) $state === 1 ? 'success' : 'warning'),
                LegacyList::userColumn('salesman', 'Salesman', bold: true),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                TextColumn::make('created_at')->label('Created At')->sortable()->toggleable(),
                TextColumn::make('edited_at')->label('Edited At')->sortable()->toggleable(),
                LegacyList::attachmentColumn('invoices'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('invoicetype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
                SelectFilter::make('invoicetax')->label('Tax')->options([1 => 'Tax', 2 => 'Tax-Free']),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Invoice $record) => \App\Filament\Resources\InvoiceAudits\InvoiceAuditResource::urlForInvoice((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible($role === 1),
                LegacyList::printLink(fn (Invoice $record) => url('/admin/print/invoice/'.$record->id))
                    ->disabled(fn (Invoice $record) => (int) $record->invoicetax === 2)
                    ->tooltip(fn (Invoice $record) => (int) $record->invoicetax === 2 ? 'Tax-free invoices cannot be printed' : null),
                ViewAction::make()->color('info'),
                EditAction::make()
                    ->disabled($editDisabled)
                    ->tooltip(fn () => Legacy::role() === 2 ? 'Salesmen cannot edit invoices' : null),
                LegacyList::deleteAction(LegacyDeleter::INVOICE, 'invoice')
                    ->disabled($editDisabled)
                    ->tooltip(fn () => Legacy::role() === 2 ? 'Salesmen cannot delete invoices' : null),
            ]);
    }
}

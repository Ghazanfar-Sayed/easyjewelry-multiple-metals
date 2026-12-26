<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\Invoice;
use App\Services\Deletion\LegacyDeleter;
use App\Support\DebitNote;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use App\Support\PostedDocument;
use App\Support\VoidedDocument;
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
 *  - rows scoped by branch and by creator (role 1 sees everyone);
 *  - Edit / Delete need invoice.edit / invoice.delete (the legacy list disabled them for role 2,
 *    which the converted Salesman role does not have);
 *  - Print disabled for tax-free invoices (invoicetax = 2);
 *  - Log link only for role 1;
 *  - delete = ajaxdelete type 9 (+ invoice audit "Deleted").
 */
class InvoicesTable
{
    /** The Metal filter's value for the old invoices of several metals (metal_type_id NULL). */
    public const MIXED_FILTER = 'mixed';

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

        return $table
            ->modifyQueryUsing(function (Builder $query) {
                branch_scope($query, 'branch', Legacy::sessionBranch());
                // own invoices = the ones the user entered (salesman is a tbl_salesman id, not a user)
                branch_scope($query, 'creator', Legacy::sessionRoleForCreator());
            })
            ->defaultSort('date', 'desc')
            ->striped()
            // the columns toggled off by default are turned on from the table's Columns menu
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
                VoidActions::statusColumn(),
                TextColumn::make('invoicerefnumber')->label('Invoice Ref')->searchable()->toggleable(isToggledHiddenByDefault: true), // still found by the search while hidden
                LegacyList::partyColumn(),
                // App\Support\DocumentMetal: the invoice's one metal ("Mixed" for an old invoice of several), when the
                // user's branch trades more than one metal (as the Metal column of Bills)
                TextColumn::make('metal_type_id')->label('Metal')
                    ->state(fn (Invoice $record) => DocumentMetal::label($record->metal_type_id))
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch())),
                TextColumn::make('items')->label('Items')->wrap()->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Invoice $record) => self::items($record)),
                LegacyList::quantityColumn()->toggleable(isToggledHiddenByDefault: true),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight')->toggleable(isToggledHiddenByDefault: true),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight'),
                LegacyList::moneyColumn('totalmaking', 'Total Making'),
                LegacyList::moneyColumn('total', 'Total Amount'),
                TextColumn::make('paid')->label('Paid')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Paid' : 'Unpaid')
                    ->color(fn ($state) => (int) $state === 1 ? 'success' : 'warning'),
                LegacyList::salesmanColumn()->toggleable(isToggledHiddenByDefault: true),
                LegacyList::userColumn('creator', 'Creator')->toggleable(isToggledHiddenByDefault: true),
                LegacyList::branchColumn()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Created At')->sortable()->toggleable(),
                TextColumn::make('edited_at')->label('Edited At')->sortable()->toggleable(),
                LegacyList::attachmentColumn('invoices')->toggleable(isToggledHiddenByDefault: true),
                EInvoiceActions::statusColumn('invoice'), // e-invoicing register (B2): Draft / Due soon / OVERDUE / Posted
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('invoicetype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
                SelectFilter::make('invoicetax')->label('Tax')->options([1 => 'Tax', 2 => 'Tax-Free']),
                SelectFilter::make('metal_type_id')->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()) + [self::MIXED_FILTER => DocumentMetal::MIXED])
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch()))
                    ->query(function (Builder $query, array $data) {
                        $value = $data['value'] ?? null;
                        if ($value === self::MIXED_FILTER) {
                            $query->whereNull('metal_type_id');
                        } elseif (is_numeric($value)) {
                            $query->where('metal_type_id', (int) $value);
                        }
                    }),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Invoice $record) => InvoiceAuditResource::urlForInvoice((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible($role === 1),
                LegacyList::printLink(fn (Invoice $record) => url('/admin/print/invoice/'.$record->id))
                    ->disabled(fn (Invoice $record) => (int) $record->invoicetax === 2)
                    ->tooltip(fn (Invoice $record) => (int) $record->invoicetax === 2 ? 'Tax-free invoices cannot be printed' : null),
                // the same invoice in the full FTA tax-invoice format (?format=fta); a debit note has its own print
                LegacyList::ftaPrintLink(fn (Invoice $record) => url('/admin/print/invoice/'.$record->id), 'invoice')
                    ->hidden(fn (Invoice $record) => DebitNote::isDebitNote($record))
                    ->disabled(fn (Invoice $record) => (int) $record->invoicetax === 2),
                LegacyList::rcmPrintLink(fn (Invoice $record) => url('/admin/print/invoice/'.$record->id), 'invoice'),
                ViewAction::make()->color('info'),
                EditAction::make()->hidden(fn ($record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record)),
                VoidActions::void(LegacyDeleter::INVOICE, fn ($record): string => DebitNote::isDebitNote($record) ? 'debit note' : 'invoice'),
                LegacyList::deleteAction(LegacyDeleter::INVOICE, 'invoice'),
            ]);
    }
}

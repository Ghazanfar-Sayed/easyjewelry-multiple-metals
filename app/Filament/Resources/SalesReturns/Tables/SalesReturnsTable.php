<?php

namespace App\Filament\Resources\SalesReturns\Tables;

use App\Filament\Resources\SalesReturnAudits\SalesReturnAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\SalesReturn;
use App\Services\Deletion\LegacyDeleter;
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

/**
 * "Metal Sales Return > View Sales Returns" (legacy viewsalesreturns.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest created first;
 *  - Edit opens the Filament edit page (legacy editsalesreturn.php);
 *  - Edit / Delete disabled once returned barcodes are sold / on layaway / on Shopify
 *    (validateeditanddeletein(7, id));
 *  - the Print button was commented out in the legacy list; it is kept here and prints the
 *    return as a (Tax) Credit Note (/admin/print/credit-note/{id});
 *  - delete = ajaxdelete type 21.
 */
class SalesReturnsTable
{
    /** The Metal filter's value for the old returns of several metals (metal_type_id NULL). */
    public const MIXED_FILTER = 'mixed';

    public const IN_TYPE = 7;

    public static function locked(SalesReturn $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('salesreturntype'),
                TextColumn::make('id')->label('Sales Return ID')->sortable()->searchable()->weight('bold'),
                VoidActions::statusColumn(),
                TextColumn::make('salesreturnrefnumber')->label('Sales Return Ref')->searchable(),
                LegacyList::partyColumn(),
                // App\Support\ReturnMetal: the return's one metal ("Mixed" for an old return of several), when the
                // user's branch trades more than one metal (as the Metal column of Bills / Invoices)
                TextColumn::make('metal_type_id')->label('Metal')
                    ->state(fn (SalesReturn $record) => DocumentMetal::label($record->metal_type_id))
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch())),
                LegacyList::quantityColumn(),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight'),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight'),
                LegacyList::moneyColumn('total', 'Total Amount'),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('creator', 'Creator'),
                TextColumn::make('created_at')->label('Created')->sortable()->toggleable(),
                TextColumn::make('edited_at')->label('Edited')->sortable()->toggleable()->color('danger'),
                LegacyList::branchColumn(),
                EInvoiceActions::statusColumn('salesreturn'), // e-invoicing register (B2): Draft / Due soon / OVERDUE / Posted
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('salesreturntype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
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
                LegacyList::link('log', 'Log', fn (SalesReturn $record) => SalesReturnAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (SalesReturn $record) => url('/admin/print/credit-note/'.$record->id)),
                LegacyList::ftaPrintLink(fn (SalesReturn $record) => url('/admin/print/credit-note/'.$record->id), 'salesreturn'),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')->hidden(fn ($record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record))
                    ->disabled(fn (SalesReturn $record) => self::locked($record))
                    ->tooltip(fn (SalesReturn $record) => self::locked($record) ? 'Returned items have been sold, put on layaway or listed on Shopify' : null),
                VoidActions::void(LegacyDeleter::SALES_RETURN, 'sales return')
                    ->disabled(fn (SalesReturn $record) => self::locked($record))
                    ->tooltip(fn (SalesReturn $record) => self::locked($record) ? 'Returned items have been sold, put on layaway or listed on Shopify' : null),
                LegacyList::deleteAction(LegacyDeleter::SALES_RETURN, 'sales return')
                    ->disabled(fn (SalesReturn $record) => ! VoidedDocument::canDelete(LegacyDeleter::SALES_RETURN) || self::locked($record))
                    ->tooltip(fn (SalesReturn $record) => ! VoidedDocument::canDelete(LegacyDeleter::SALES_RETURN) ? VoidedDocument::ADMIN_ONLY_DELETE
                        : (self::locked($record) ? 'Returned items have been sold, put on layaway or listed on Shopify' : null)),
            ]);
    }
}

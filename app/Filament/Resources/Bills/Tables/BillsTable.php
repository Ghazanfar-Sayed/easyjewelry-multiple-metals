<?php

namespace App\Filament\Resources\Bills\Tables;

use App\Filament\Resources\BillAudits\BillAuditResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\VoidActions;
use App\Models\Bill;
use App\Services\Deletion\LegacyDeleter;
use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use App\Support\PostedDocument;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
 *  - the numerical filter box (column + = / >= / <= / between) of the newer legacy page;
 *  - delete = ajaxdelete type 16.
 */
class BillsTable
{
    public const IN_TYPE = 1;

    /** The Metal filter's value for the old bills of several metals (metal_type_id NULL). */
    public const MIXED_FILTER = 'mixed';

    public static function locked(Bill $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    /** Legacy viewbills.php "Filter Column" options => tbl_bill column. */
    public const NUMERIC_FILTER_COLUMNS = [
        'totalquantity' => 'Total Quantity',
        'totalgweight' => 'Total G.Weight',
        'totalpweight' => 'Total P.Weight',
        'totalmaking' => 'Total Making',
        'total' => 'Total Amount',
    ];

    public const NUMERIC_FILTER_OPERATORS = [
        'eq' => 'Equal to (=)',
        'gte' => 'Greater or Equal (≥)',
        'lte' => 'Smaller or Equal (≤)',
        'between' => 'Between',
    ];

    /**
     * Legacy numerical filter box: no value = no filter; "between" without a second
     * value means >= the first one; the two ends of "between" may be given in any order.
     */
    public static function numericFilter(): Filter
    {
        $number = fn ($value): ?float => is_numeric(str_replace(',', '', (string) $value)) ? (float) str_replace(',', '', (string) $value) : null;

        return Filter::make('numeric')
            ->label('Amount filter')
            ->schema([
                Select::make('column')->label('Filter Column')->options(self::NUMERIC_FILTER_COLUMNS)->default('total')->selectablePlaceholder(false)->live(),
                Select::make('op')->label('Condition')->options(self::NUMERIC_FILTER_OPERATORS)->default('eq')->selectablePlaceholder(false)->live(),
                TextInput::make('value')->label('Value')->placeholder('0.00'),
                TextInput::make('to')->label('To Value')->placeholder('0.00')
                    ->visible(fn (Get $get): bool => $get('op') === 'between'),
            ])
            ->columns(2)
            ->query(function (Builder $query, array $data) use ($number): Builder {
                $column = array_key_exists($data['column'] ?? '', self::NUMERIC_FILTER_COLUMNS) ? $data['column'] : 'total';
                $value = $number($data['value'] ?? null);
                $to = $number($data['to'] ?? null);

                if ($value === null) {
                    return $query;
                }

                return match ($data['op'] ?? 'eq') {
                    'gte' => $query->where($column, '>=', $value),
                    'lte' => $query->where($column, '<=', $value),
                    'between' => $to === null
                        ? $query->where($column, '>=', $value)
                        : $query->whereBetween($column, [min($value, $to), max($value, $to)]),
                    default => $query->where($column, '=', $value),
                };
            })
            ->indicateUsing(function (array $data) use ($number): array {
                $value = $number($data['value'] ?? null);
                if ($value === null) {
                    return [];
                }

                $label = self::NUMERIC_FILTER_COLUMNS[$data['column'] ?? 'total'] ?? 'Total Amount';
                $to = $number($data['to'] ?? null);

                return [match ($data['op'] ?? 'eq') {
                    'gte' => $label.' ≥ '.$value,
                    'lte' => $label.' ≤ '.$value,
                    'between' => $to === null ? $label.' ≥ '.$value : $label.' between '.min($value, $to).' and '.max($value, $to),
                    default => $label.' = '.$value,
                }];
            });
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
            // the columns toggled off by default are turned on from the table's Columns menu
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::fixUnfixColumn('billtype'),
                TextColumn::make('id')->label('Bill ID')->sortable()->searchable()->weight('bold'),
                VoidActions::statusColumn(),
                TextColumn::make('billrefnumber')->label('Bill Ref')->searchable()->toggleable(isToggledHiddenByDefault: true), // still found by the search while hidden
                LegacyList::partyColumn(),
                // App\Support\DocumentMetal: the bill's one metal ("Mixed" for an old bill of several), when the
                // user's branch trades more than one metal (as the Metal column of Barcodes / Loans)
                TextColumn::make('metal_type_id')->label('Metal')
                    ->state(fn (Bill $record) => DocumentMetal::label($record->metal_type_id))
                    ->visible(fn () => MetalDocumentSplit::shown(Legacy::sessionBranch())),
                LegacyList::quantityColumn()->toggleable(isToggledHiddenByDefault: true)
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: 0)),
                LegacyList::weightColumn('totalgweight', 'Total G.Weight')->toggleable(isToggledHiddenByDefault: true)
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $weightAccuracy)),
                LegacyList::weightColumn('totalpweight', 'Total P.Weight')
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $weightAccuracy)),
                LegacyList::moneyColumn('totalmaking', 'Total Making')->toggleable(isToggledHiddenByDefault: true)
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $amountAccuracy)),
                LegacyList::moneyColumn('total', 'Total Amount')->toggleable(isToggledHiddenByDefault: true)
                    ->summarize(Sum::make()->label('Grand total')->numeric(decimalPlaces: $amountAccuracy)),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('purchaser', 'Purchaser', bold: true)->toggleable(isToggledHiddenByDefault: true),
                LegacyList::userColumn('creator', 'Creator')->toggleable(isToggledHiddenByDefault: true),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
                LegacyList::attachmentColumn('bills')->toggleable(isToggledHiddenByDefault: true),
                EInvoiceActions::statusColumn('bill'), // e-invoicing register (B2): Draft / Due soon / OVERDUE / Posted
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('billtype')->label('Type')->options([1 => 'Unfix', 2 => 'Fix']),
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
                self::numericFilter(),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (Bill $record) => BillAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (Bill $record) => url('/admin/print/bill/'.$record->id)),
                // a bill under a self-billing agreement: the Self-Billed Tax Invoice (SBI-n, ?format=fta)
                LegacyList::ftaPrintLink(fn (Bill $record) => url('/admin/print/bill/'.$record->id), 'bill')
                    ->visible(fn (Bill $record) => TaxInvoice::billSelfBilled((object) $record->getAttributes())),
                LegacyList::rcmPrintLink(fn (Bill $record) => url('/admin/print/bill/'.$record->id), 'bill'),
                ViewAction::make()->color('info'),
                LegacyList::editLink(fn (Bill $record) => BillResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn () => LegacyAccess::allows('editbill'))->hidden(fn ($record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record))
                    ->disabled(fn (Bill $record) => self::locked($record))
                    ->tooltip(fn (Bill $record) => self::locked($record) ? 'Items of this bill have been sold, put on layaway or listed on Shopify - use Edit Wholesale' : null),
                LegacyList::link('view_wholesale', 'View Wholesale', fn (Bill $record) => BillResource::getUrl('view-wholesale', ['record' => $record]), 'info', Heroicon::OutlinedEye),
                LegacyList::link('edit_wholesale', 'Edit Wholesale', fn (Bill $record) => BillResource::getUrl('edit-wholesale', ['record' => $record]), 'warning', Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => LegacyAccess::allows('editbillwholesale'))->hidden(fn ($record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record)),
                VoidActions::void(LegacyDeleter::BILL, 'bill')
                    ->disabled(fn (Bill $record) => self::locked($record))
                    ->tooltip(fn (Bill $record) => self::locked($record) ? 'Items of this bill have been sold, put on layaway or listed on Shopify' : null),
                LegacyList::deleteAction(LegacyDeleter::BILL, 'bill')
                    ->disabled(fn (Bill $record) => ! VoidedDocument::canDelete(LegacyDeleter::BILL) || self::locked($record))
                    ->tooltip(fn (Bill $record) => ! VoidedDocument::canDelete(LegacyDeleter::BILL) ? VoidedDocument::ADMIN_ONLY_DELETE
                        : (self::locked($record) ? 'Items of this bill have been sold, put on layaway or listed on Shopify' : null)),
            ]);
    }
}

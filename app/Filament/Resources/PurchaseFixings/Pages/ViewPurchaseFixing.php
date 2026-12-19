<?php

namespace App\Filament\Resources\PurchaseFixings\Pages;

use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use App\Support\DocumentMetal;
use App\Support\HedgeFixingVoucher;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PurchaseFixingHedge;
use App\Support\PurchaseFixingMath;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Read-only "View Purchase Fixing" (the Classic /viewpurchasefixing). Figures as stored; negative
 * amounts show in parentheses, like the print sheet's rounding.
 */
class ViewPurchaseFixing extends ViewRecord
{
    protected static string $resource = PurchaseFixingResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewpurchasefixing', 'viewpurchasefixings']);
    }

    /** validatepermission($sessionbranch, $branch) of the Classic page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Fixing & Premium '.PurchaseFixing::numberOf($this->getRecord());
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->color('warning'),
            // the A4 voucher print (purchase_fixing.print), served by the panel (no Classic route)
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('success')
                ->url(fn () => route('admin.print.purchase-fixing', ['id' => $this->getRecord()->getKey()]))
                ->openUrlInNewTab()
                ->visible(fn () => PurchaseFixingResource::canPrint()),
            // the Purchase / Sales Fixing Hedge Voucher of the fixing the voucher raised (with its stones)
            Action::make('hedgeVoucher')
                ->label('Hedge Voucher')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->url(fn () => HedgeFixingVoucher::url('fixing', (int) PurchaseFixingHedge::fixingId((int) $this->getRecord()->getKey())))
                ->openUrlInNewTab()
                ->visible(fn () => HedgeFixingVoucher::canPrint('fixing') && PurchaseFixingHedge::fixingId((int) $this->getRecord()->getKey()) !== null),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();
        $rateAccuracy = PurchaseFixingMath::RATE_ACCURACY;
        $money = fn ($value) => ($value < 0 ? '(' : '').number_format(abs((float) $value), (int) cfg('amount_accuracy')).($value < 0 ? ')' : '');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Fixing & Premium')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('id')->label('Document No')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => PurchaseFixing::numberOf($record)),
                        TextEntry::make('fixing_type')->label('Fixing Type')->badge()
                            ->formatStateUsing(fn ($state) => PurchaseFixing::typeLabel($state))
                            ->color(fn ($state) => (int) $state === PurchaseFixing::TYPE_HEDGE ? 'warning' : 'success'),
                        TextEntry::make('position')->label('Position')->badge()
                            ->formatStateUsing(fn ($state) => PurchaseFixing::positionLabel($state))
                            ->color(fn ($state) => (int) $state === PurchaseFixing::POSITION_SELL ? 'warning' : 'success'),
                        TextEntry::make('metal_type_id')->label('Metal')
                            ->state(fn (PurchaseFixing $record) => DocumentMetal::label($record->metal_type_id)),
                        TextEntry::make('reference_number')->label('Reference No')->placeholder('-'),
                        TextEntry::make('date')->label('Document Date')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::date($record->date)),
                        TextEntry::make('reference_date')->label('Reference Date')->placeholder('-')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::date($record->reference_date) ?: '-'),
                        TextEntry::make('terms_of_payment')->label('Terms of Payment')->placeholder('-'),
                        TextEntry::make('due_date')->label('Due Date')->placeholder('-')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::date($record->due_date) ?: '-'),
                        TextEntry::make('party')->label(fn (PurchaseFixing $record) => (int) $record->position === PurchaseFixing::POSITION_SELL ? 'Customer' : 'Supplier')
                            ->state(fn (PurchaseFixing $record) => fetchpartyname($record->party)),
                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (PurchaseFixing $record) => fetchcurrencyabb($record->currency)),
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->exchangerate, $exchangeAccuracy)),
                        TextEntry::make('memo')->label('Notes')->placeholder('-')->columnSpan(2),
                    ]),

                Section::make('Item')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('gross_weight')->label('Gross Weight (GMS)')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::weight($record->gross_weight)),
                        TextEntry::make('stone_weight')->label('Stone Weight (GMS)')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::weight($record->stone_weight)),
                        TextEntry::make('net_weight')->label('Net Weight (GMS)')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::weight($record->net_weight)),
                        TextEntry::make('pure_weight')->label('Actual Pure Wt. (GMS)')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => DocumentViewActions::weight($record->pure_weight)),
                        TextEntry::make('metal_rate')->label('Metal Rate')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->metal_rate, $rateAccuracy).' '.fetchcurrencyabb($record->rate_currency).'@'.number_format((float) $record->metal_rate_exch, $rateAccuracy).'/'.$record->rate_uom),
                        TextEntry::make('premium_rate')->label('Premium Rate')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->premium_rate, $rateAccuracy).' '.fetchcurrencyabb($record->premium_currency).'@'.number_format((float) $record->premium_exch, $rateAccuracy).'/'.$record->premium_uom),
                        TextEntry::make('metal_rate_aed')->label('Metal Rate (AED/g)')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->metal_rate_aed, $rateAccuracy)),
                        TextEntry::make('premium_rate_aed')->label('Premium Rate (AED/g)')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->premium_rate_aed, $rateAccuracy)),
                        TextEntry::make('metal_value')->label('Metal Value (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->metal_value)),
                        TextEntry::make('premium_value')->label('Premium Value (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->premium_value)),
                        TextEntry::make('stone_rate')->label('Stone Rate (AED/g)')
                            ->state(fn (PurchaseFixing $record) => number_format((float) $record->stone_rate, $rateAccuracy)),
                        TextEntry::make('stone_value')->label('Stone Value (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->stone_value)),
                        TextEntry::make('gross_amount')->label('Total Amount (AED)')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => $money($record->gross_amount)),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('gross_amount')->label('Gross Amount (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->gross_amount)),
                        TextEntry::make('rounding')->label('Rounding (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->rounding)),
                        TextEntry::make('discount')->label('Discount (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->discount)),
                        TextEntry::make('additional_charges')->label('Add. Charges (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->additional_charges)),
                        TextEntry::make('net_amount')->label('Net Amount (AED)')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => $money($record->net_amount)),
                        TextEntry::make('cash_payment')->label('Cash Payment (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->cash_payment)),
                        TextEntry::make('other_payment')->label('Other Payment (AED)')
                            ->state(fn (PurchaseFixing $record) => $money($record->other_payment)),
                        TextEntry::make('outstanding')->label('Outstanding (AED)')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => $money($record->outstanding)),
                        TextEntry::make('total')->label('Total Amount (AED)')->weight('bold')
                            ->state(fn (PurchaseFixing $record) => $money($record->total)),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (PurchaseFixing $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (PurchaseFixing $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (PurchaseFixing $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (PurchaseFixing $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}

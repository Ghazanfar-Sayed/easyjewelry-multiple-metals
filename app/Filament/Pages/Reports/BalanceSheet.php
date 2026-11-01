<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Models\Account;
use App\Models\PartyType;
use App\Services\BalanceSheetDifference;
use App\Support\BalanceCache;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for balancesheet1.php (Balancesheet1Controller) —
 * "Reports > Balance Sheet": one table with the three legacy blocks
 * "Capital (Partners & Equities)", "Stock & Liabilities" and "Difference".
 *
 * Access: the legacy sidebar showed this entry only to an admin whose session branch is 0
 * (role == 1 and branch == 0), so canAccess() repeats exactly that.
 *
 * The legacy page had NO filter bar; ?fromdate / ?todate were read from the query string
 * only (the to-date reaches fetchpartbal, both reach fetchaccountbal), so this page keeps
 * the same behaviour: no inputs, the URL is the only way to move the range.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - nothing on this page is branch-scoped except the non-barcode stock, which uses the
 *    session branch through fetchavailabilitynonbarcodes();
 *  - every currency conversion multiplies by number_format(rate, amount_accuracy), i.e.
 *    the rate is rounded to the amount accuracy first;
 *  - the "Metal Stock" figure is the pure weight of the barcodes with available = 0 plus
 *    the non-barcode availability, and an item that is neither barcodeable 1 nor 2 keeps
 *    the *previous* item's quantity/weights (the legacy variables were never reset);
 *  - "Metal Stock Making" is sum(unitmaking * gweight) over the same barcodes, plus, for
 *    non-barcoded items, fetchnonbarcodemakingrate() x the weight used above (0 until some
 *    document gives that stock a rate);
 *  - the VAT liability block ignores the date range completely (no BETWEEN at all) and is
 *    negated before it is added to the total.
 *
 * Deviation: capital prints positive (Account::capital()), not with the ledger's minus, so the
 * legacy "Total" block is now "Difference": "Stock & Liabilities" less capital, 0 when the books agree.
 * Added: under it, how the amount received on sales, tax included, becomes that Difference (App\Services\BalanceSheetDifference).
 */
class BalanceSheet extends Page implements HasTable
{
    use CachesBalances;
    use InteractsWithTable;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Balance Sheet';

    protected static ?string $title = 'Balance Sheet';

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'reports/balance-sheet';

    protected string $view = 'filament.pages.reports.plain-table-page';

    /** ?fromdate / ?todate — the legacy page had no inputs for them. */
    public ?string $fromdate = null;

    public ?string $todate = null;

    /** Legacy sidebar rule: admins whose session branch is 0. */
    public static function canAccess(): bool
    {
        return Legacy::role() === 1 && Legacy::branch() === 0;
    }

    public function mount(): void
    {
        $this->fromdate = request()->query('fromdate') !== null ? (string) request()->query('fromdate') : null;
        $this->todate = request()->query('todate') !== null ? (string) request()->query('todate') : null;
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction()];
    }

    protected function extraPrintQuery(): array
    {
        return ['fromdate' => $this->fromdate, 'todate' => $this->todate];
    }

    /**
     * Balancesheet1Controller::index(), flattened into the row list of the single legacy table.
     *
     * @return array<int, array<string, mixed>>
     */
    public function build(?string $getfromdate, ?string $gettodate): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmParties($gettodate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = ReportPage::weightAccuracy();
        $amount_accuracy = ReportPage::amountAccuracy();

        $base = $this->currencyAbb(1);
        $weight = fn (float $v): string => number_format($v, $weight_accuracy).' <b>g</b>';
        $money = fn (float $v, ?string $abb = null): string => number_format($v, $amount_accuracy).' <b>'.e($abb ?? $base).'</b>';
        $rate = fn (int|string|null $currency): float => (float) number_format($this->exchangeRate($currency), $amount_accuracy);

        $rows = [];

        // ---------------- Capital (Partners & Equities) ----------------
        $rows[] = self::sectionRow('Capital (Partners & Equities)');

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        foreach (DB::table('tbl_party')->whereIn('type', PartyType::partnerIds())->get() as $rowparty) {
            $balances = $this->partBal($rowparty->id, $gettodate);
            $metalbalance = (float) $balances[1];
            $currencybalance = (float) $balances[2];

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * $rate($rowparty->currency));

            $rows[] = [
                'type' => '<b>'.e((string) fetchbranchname($rowparty->branch)).'</b> : '
                    .e((string) fetchpartyname($rowparty->id)).' ('.e($this->currencyAbb($rowparty->currency)).')',
                'metal' => $weight(Account::capital($metalbalance)),
                'currency' => $money(Account::capital($currencybalance), $this->currencyAbb($rowparty->currency)),
                'url' => PartyStatement::getUrl().'?party='.$rowparty->id,
                'section' => false,
                'total' => false,
            ];
        }

        $tttmetalbalance = $totalmetalbalance;
        $tttcurrencybalance = $totalcurrencybalance;

        // the partners above are the breakdown of the Shareholders account
        $rows[] = self::totalRow($weight(Account::capital($totalmetalbalance)), $money(Account::capital($totalcurrencybalance)), Account::shareholdersLabel());

        // ---------------- Stock & Liabilities ----------------
        $rows[] = self::sectionRow('Stock & Liabilities');

        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $ttotalmetalbalance = 0;
        $ttotalcurrencybalance = 0;

        // Legacy left $quantity/$gweight/$pweight from the previous item when barcodeable
        // was neither 1 nor 2.
        $quantity = 0;
        $gweight = 0;
        $pweight = 0;
        $tnonbarcodemaking = 0.0;

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            if ($rowitem->barcodeable == 1) {
                $rowsubdetails = DB::table('tbl_item_barcode')
                    ->where('available', 0)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $quantity = (float) ($rowsubdetails->tquantity ?? 0);
                $gweight = (float) ($rowsubdetails->tgweight ?? 0);
                $pweight = (float) ($rowsubdetails->tpweight ?? 0);
            } elseif ($rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight] = fetchavailabilitynonbarcodes($rowitem->id, $sessionbranch);

                // Non-barcoded stock carries a making rate of its own now
                // (tbl_item_nonbarcode.unitmaking, set by purchases/openings and re-stated by a
                // metal revaluation), so it no longer contributes exactly zero making. The rate is
                // multiplied by the weight THIS REPORT uses, so the making and the weight beside
                // it come from the same figure. 0 until some document gives that stock a rate.
                $tnonbarcodemaking += fetchnonbarcodemakingrate($rowitem->id, $sessionbranch) * (float) $gweight;
            }

            $tquantity += $quantity;
            $tgweight += $gweight;
            $tpweight += $pweight;
        }

        $ttotalmetalbalance += $tpweight;

        $rowsubdetails = DB::table('tbl_item_barcode')->where('available', 0)
            ->selectRaw('sum(unitmaking * gweight) as tmakingcost')->first();
        $tmakingcost = (float) ($rowsubdetails->tmakingcost ?? 0) + $tnonbarcodemaking;

        $ttotalcurrencybalance += $tmakingcost;

        $rows[] = self::figureRow('Metal Stock', $weight($tpweight), $money(0), ItemResource::getUrl('index'));
        $rows[] = self::figureRow('Metal Stock Making', $weight(0), $money($tmakingcost), ItemResource::getUrl('index'));

        // Party Balance (legacy types 1, 2, 5 — every type that is not a partner type)
        $partymetalbalance = 0;
        $partycurrencybalance = 0;

        $parties = DB::table('tbl_party')->whereIn('type', PartyType::regularIds())->orderBy('type', 'asc')->get();

        foreach ($parties as $rowparty) {
            $balances = $this->partBal($rowparty->id, $gettodate);

            $partymetalbalance += (float) $balances[1];
            $partycurrencybalance += ((float) $balances[2] * $rate($rowparty->currency));
        }

        $ttotalmetalbalance += $partymetalbalance;
        $ttotalcurrencybalance += $partycurrencybalance;

        $rows[] = self::figureRow('Party Balance', $weight($partymetalbalance), $money($partycurrencybalance), PartyBalances::getUrl());

        // Account groups
        foreach ([1 => 'Bank', 5 => 'Liability', 6 => 'Current Asset', 7 => 'Fix/Deposit Asset', 8 => 'Long Term Liability', 9 => 'Loan'] as $accounttype => $label) {
            $groupcurrencybalance = 0;

            foreach (DB::table('tbl_account')->where('type', $accounttype)->get() as $rowaccount) {
                $currencybalance = (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

                $groupcurrencybalance += ($currencybalance * $rate($rowaccount->currency));
            }

            $ttotalcurrencybalance += $groupcurrencybalance;

            // legacy printed "Bank Balance" for the Bank group
            $rows[] = self::figureRow($label === 'Bank' ? 'Bank Balance' : $label, $weight(0), $money($groupcurrencybalance), ChartOfAccounts::getUrl());
        }

        // VAT Liability — no date range at all in the legacy queries
        $vatbalance = 0;

        $vatbalance += self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where  invoicetax=1 AND invoicetype=1 ')
            + self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_invoice where  invoicetax=1  AND invoicetype=2 ');

        $vatbalance -= self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_sales_return where  salesreturntax=1 AND salesreturntype=1 ')
            + self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_sales_return where  salesreturntax=1 AND salesreturntype=2 ');

        $vatbalance -= self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where billtax=1 AND billtype=1 ')
            + self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_bill where  billtype=2  AND billtax=1 ');

        $vatbalance += self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_purchase_return where  purchasereturntax=1 AND purchasereturntype=1 ')
            + self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_purchase_return where  purchasereturntax=1  AND purchasereturntype=2 ');

        $vatbalance -= self::sum('select sum((total-subtotal) * exchangerate) as stotal from tbl_expense_main');

        $vatbalance -= self::sum('select sum(amount) as stotal from tbl_transaction_currency where  type=1 AND party=0 AND currency=1 ');

        $vatbalance += self::sum('select sum(amount) as stotal from tbl_transaction_currency where  type=2 AND party=0 AND currency=1 ');

        $vatbalance = -1 * $vatbalance;
        $ttotalcurrencybalance += $vatbalance;

        $rows[] = self::figureRow('VAT Liability', $weight(0), $money($vatbalance), ChartOfAccounts::getUrl());

        $rows[] = self::totalRow($weight($ttotalmetalbalance), $money($ttotalcurrencybalance));

        // ---------------- Difference ----------------
        // the balances behind capital are still the ledger's, credit minus
        $rows[] = self::sectionRow('Difference');
        $rows[] = self::totalRow(
            $weight($ttotalmetalbalance + $tttmetalbalance),
            $money($ttotalcurrencybalance + $tttcurrencybalance),
        );

        // ---------------- How the Difference is made up ----------------
        $rows[] = self::sectionRow(BalanceSheetDifference::TITLE);

        foreach (app(BalanceSheetDifference::class)->lines($ttotalcurrencybalance + $tttcurrencybalance, $vatbalance, $gettodate) as $line) {
            $rows[] = self::figureRow($line['label'], '', $money($line['amount']), null);
        }

        $rows[] = self::totalRow(
            $weight($ttotalmetalbalance + $tttmetalbalance),
            $money($ttotalcurrencybalance + $tttcurrencybalance),
            'Difference',
        );

        return $rows;
    }

    /** @return array<string, mixed> */
    protected static function sectionRow(string $label): array
    {
        return ['type' => e($label), 'metal' => '', 'currency' => '', 'url' => null, 'section' => true, 'total' => false];
    }

    /** @return array<string, mixed> */
    protected static function totalRow(string $metal, string $currency, string $label = ''): array
    {
        return ['type' => $label === '' ? '' : '<b>'.e($label).'</b>', 'metal' => $metal, 'currency' => $currency, 'url' => null, 'section' => false, 'total' => true];
    }

    /** @return array<string, mixed> */
    protected static function figureRow(string $label, string $metal, string $currency, ?string $url): array
    {
        return ['type' => '<b>'.e($label).'</b>', 'metal' => $metal, 'currency' => $currency, 'url' => $url, 'section' => false, 'total' => false];
    }

    protected static function sum(string $sql): float
    {
        return (float) (DB::selectOne($sql)->stotal ?? 0);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->build($this->fromdate, $this->todate))
            ->paginated(false)
            ->striped(false)
            ->columns([
                ReportPage::cell('type', 'Type')
                    ->wrap()
                    ->size(fn (array $record) => $record['section'] ? TextSize::Large : null)
                    ->weight(fn (array $record) => $record['section'] ? 'bold' : null),
                ReportPage::cell('metal', 'Metal Balance')->alignEnd()
                    ->weight(fn (array $record) => $record['total'] ? 'bold' : null),
                ReportPage::cell('currency', 'Currency Balance')->alignEnd()
                    ->weight(fn (array $record) => $record['total'] ? 'bold' : null),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['url'])
                    ->visible(fn (array $record): bool => filled($record['url'])),
            ]);
    }
}

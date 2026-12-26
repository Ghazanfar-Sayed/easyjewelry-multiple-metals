<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Models\Account;
use App\Models\PartyType;
use App\Services\BalanceSheetDifference;
use App\Services\MetalPosition;
use App\Services\PartyBalanceService;
use App\Services\VatLedger;
use App\Support\AccountCodes;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PostDatedCheque;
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
 *  - FTA plan F11: the VAT liability is the VAT Report's balance (App\Services\VatLedger) up to the
 *    sheet's date, negated before it is added to the total (the legacy block ignored the date).
 *
 * Deviation: capital prints positive (Account::capital()), not with the ledger's minus, so the
 * legacy "Total" block is now "Difference": "Stock & Liabilities" less capital, 0 when the books agree.
 * Added: under it, how the amount received on sales, tax included, becomes that Difference (App\Services\BalanceSheetDifference).
 *
 * Added with the metal types: one gram column per metal, no metal tabs — Type | Gold Balance | Silver
 * Balance | … (every metal the branch shown trades, Metal::options(), Gold first) | Currency Balance. Each
 * metal column holds that metal's own pure grams only, never added across metals: partners and Party
 * Balance by PartyBalanceService::metalBalances(), Metal Stock by the metal of its items
 * (App\Services\MetalPosition::columns()). The totals and the Difference are per metal (that metal's grams
 * difference); Metal Stock Making and the money-only lines show 0 g in every metal column, the lines of
 * "How the Difference is made up" none. A branch with Gold only shows Gold Balance + Currency Balance.
 * The Currency Balance column is unchanged. Print and Export carry every column (the PDF turns landscape
 * past six columns, App\Services\Reports\ReportFile). Twin: Balancesheet1Controller.
 */
class BalanceSheet extends Page implements HasTable
{
    use CachesBalances;
    use ExportsReport;
    use InteractsWithTable;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?string $navigationLabel = 'Balance Sheet';

    protected static ?string $title = 'Balance Sheet';

    protected static ?int $navigationSort = 2;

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
        return [$this->printAction(), $this->exportAction()];
    }

    protected function extraPrintQuery(): array
    {
        return ['fromdate' => $this->fromdate, 'todate' => $this->todate];
    }

    /**
     * The gram columns: every metal the branch shown trades (every metal for an admin of all branches),
     * Gold first.
     *
     * @return array<int, string> metal type id => name
     */
    public function metals(): array
    {
        return Metal::options(Legacy::sessionBranch());
    }

    /** The row key of a metal's gram column ('metal_1' for Gold). */
    public static function metalKey(int $metal): string
    {
        return 'metal_'.$metal;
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
        // the gram columns: one per metal, each holding that metal's own pure grams (never added across metals)
        $metals = $this->metals();
        $zero = MetalPosition::columns([], $metals);
        $weight = fn (array $grams): array => array_map(fn (float $v): string => number_format($v, $weight_accuracy).' <b>g</b>', $grams);
        $capital = fn (array $grams): array => array_map(fn (float $v): float => Account::capital($v), $grams);
        $money = fn (float $v, ?string $abb = null): string => number_format($v, $amount_accuracy).' <b>'.e($abb ?? $base).'</b>';
        $rate = fn (int|string|null $currency): float => (float) number_format($this->exchangeRate($currency), $amount_accuracy);

        $rows = [];

        // ---------------- Capital (Partners & Equities) ----------------
        $rows[] = $this->sectionRow('Capital (Partners & Equities)');

        $totalmetalbalance = $zero;
        $totalcurrencybalance = 0;

        $partners = DB::table('tbl_party')->whereIn('type', PartyType::partnerIds())->get();
        $partnermetals = PartyBalanceService::metalBalances($partners->pluck('id'), $gettodate);

        foreach ($partners as $rowparty) {
            $balances = $this->partBal($rowparty->id, $gettodate);
            $metalbalance = MetalPosition::columns($partnermetals[(int) $rowparty->id] ?? [], $metals);
            $currencybalance = (float) $balances[2];

            $totalmetalbalance = MetalPosition::plus($totalmetalbalance, $metalbalance);
            $totalcurrencybalance += ($currencybalance * $rate($rowparty->currency));

            $rows[] = $this->row(
                '<b>'.e((string) fetchbranchname($rowparty->branch)).'</b> : '
                    .e((string) fetchpartyname($rowparty->id)).' ('.e($this->currencyAbb($rowparty->currency)).')',
                $weight($capital($metalbalance)),
                $money(Account::capital($currencybalance), $this->currencyAbb($rowparty->currency)),
                PartyStatement::getUrl().'?party='.$rowparty->id,
            );
        }

        $tttmetalbalance = $totalmetalbalance;
        $tttcurrencybalance = $totalcurrencybalance;

        // the partners above are the breakdown of the Shareholders account
        $rows[] = $this->totalRow($weight($capital($totalmetalbalance)), $money(Account::capital($totalcurrencybalance)), Account::shareholdersLabel());

        // ---------------- Stock & Liabilities ----------------
        $rows[] = $this->sectionRow('Stock & Liabilities');

        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $ttotalmetalbalance = $zero;
        $ttotalcurrencybalance = 0;

        // Legacy left $quantity/$gweight/$pweight from the previous item when barcodeable
        // was neither 1 nor 2.
        $quantity = 0;
        $gweight = 0;
        $pweight = 0;
        $tnonbarcodemaking = 0.0;
        // the pure weight per metal of the items (Metal Stock)
        $stockmetals = [];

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
            $itemmetal = Metal::normalise($rowitem->metal_type_id ?? null);
            $stockmetals[$itemmetal] = ($stockmetals[$itemmetal] ?? 0.0) + $pweight;
        }

        $stockgrams = MetalPosition::columns($stockmetals, $metals);
        $ttotalmetalbalance = MetalPosition::plus($ttotalmetalbalance, $stockgrams);

        $rowsubdetails = DB::table('tbl_item_barcode')->where('available', 0)
            ->selectRaw('sum(unitmaking * gweight) as tmakingcost')->first();
        $tmakingcost = (float) ($rowsubdetails->tmakingcost ?? 0) + $tnonbarcodemaking;

        $ttotalcurrencybalance += $tmakingcost;

        $rows[] = $this->figureRow('Metal Stock', $weight($stockgrams), $money(0), ItemResource::getUrl('index'));
        $rows[] = $this->figureRow('Metal Stock Making', $weight($zero), $money($tmakingcost), ItemResource::getUrl('index'));

        // Party Balance (legacy types 1, 2, 5 — every type that is not a partner type)
        $partycurrencybalance = 0;

        $parties = DB::table('tbl_party')->whereIn('type', PartyType::regularIds())->orderBy('type', 'asc')->get();

        foreach ($parties as $rowparty) {
            $balances = $this->partBal($rowparty->id, $gettodate);

            $partycurrencybalance += ((float) $balances[2] * $rate($rowparty->currency));
        }

        $partymetalbalance = MetalPosition::columns(MetalPosition::partyBalances($parties->pluck('id'), $gettodate), $metals);
        $ttotalmetalbalance = MetalPosition::plus($ttotalmetalbalance, $partymetalbalance);
        $ttotalcurrencybalance += $partycurrencybalance;

        $rows[] = $this->figureRow('Party Balance', $weight($partymetalbalance), $money($partycurrencybalance), PartyBalances::getUrl());

        // Account groups
        foreach ([Account::BANK => 'Bank', Account::CASH => 'Cash', 5 => 'Liability', 6 => 'Current Asset', 7 => 'Fix/Deposit Asset', 8 => 'Long Term Liability', 9 => 'Loan'] as $accounttype => $label) {
            $groupcurrencybalance = 0;

            foreach (DB::table('tbl_account')->where('type', $accounttype)->get() as $rowaccount) {
                $currencybalance = (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

                $groupcurrencybalance += ($currencybalance * $rate($rowaccount->currency));
            }

            $ttotalcurrencybalance += $groupcurrencybalance;

            // legacy printed "Bank Balance" for the Bank group; Cash reads the same way
            $rows[] = $this->figureRow(in_array($accounttype, Account::MONEY_TYPES, true) ? $label.' Balance' : $label, $weight($zero), $money($groupcurrencybalance), ChartOfAccounts::getUrl());
        }

        // VAT Liability — FTA plan F11: the VAT Report's balance (App\Services\VatLedger) from the
        // beginning to the sheet's date, every branch, negated like the legacy block (which ignored
        // the date completely)
        $vatbalance = -1 * app(VatLedger::class)->balance(null, $gettodate);

        $ttotalcurrencybalance += $vatbalance;

        // named and signed as on the Chart of Accounts (it said "VAT Liability")
        $rows[] = $this->figureRow(AccountCodes::vatPayableLabel(), $weight($zero), $money($vatbalance), ChartOfAccounts::getUrl());

        // post dated cheques issued: owed until the bank pays them on their cheque date (App\Support\PostDatedCheque)
        $postdated = -1 * PostDatedCheque::balance(null, $gettodate);
        $ttotalcurrencybalance += $postdated;
        if (round($postdated, $amount_accuracy) != 0) {
            $rows[] = $this->figureRow(PostDatedCheque::label(), $weight($zero), $money($postdated), ChartOfAccounts::getUrl());
        }

        $rows[] = $this->totalRow($weight($ttotalmetalbalance), $money($ttotalcurrencybalance));

        // ---------------- Difference ----------------
        // the balances behind capital are still the ledger's, credit minus; per metal, that metal's grams
        $differencegrams = MetalPosition::plus($ttotalmetalbalance, $tttmetalbalance);

        $rows[] = $this->sectionRow('Difference');
        $rows[] = $this->totalRow(
            $weight($differencegrams),
            $money($ttotalcurrencybalance + $tttcurrencybalance),
        );

        // ---------------- How the Difference is made up ----------------
        $rows[] = $this->sectionRow(BalanceSheetDifference::TITLE);

        foreach (app(BalanceSheetDifference::class)->lines($ttotalcurrencybalance + $tttcurrencybalance, $vatbalance, $gettodate) as $line) {
            // money lines only: no grams
            $rows[] = $this->figureRow($line['label'], array_map(fn () => '', $zero), $money($line['amount']), null);
        }

        $rows[] = $this->totalRow(
            $weight($differencegrams),
            $money($ttotalcurrencybalance + $tttcurrencybalance),
            'Difference',
        );

        return $rows;
    }

    /**
     * One row of the table: the type, a cell per metal column (metalKey()), the currency.
     *
     * @param  array<int, string>  $metals  metal type id => cell
     * @return array<string, mixed>
     */
    protected function row(string $type, array $metals, string $currency, ?string $url, bool $section = false, bool $total = false): array
    {
        $row = ['type' => $type];

        foreach ($metals as $metal => $cell) {
            $row[self::metalKey((int) $metal)] = $cell;
        }

        return $row + ['currency' => $currency, 'url' => $url, 'section' => $section, 'total' => $total];
    }

    /** @return array<string, mixed> */
    protected function sectionRow(string $label): array
    {
        return $this->row(e($label), array_map(fn () => '', $this->metals()), '', null, section: true);
    }

    /**
     * @param  array<int, string>  $metals  metal type id => cell
     * @return array<string, mixed>
     */
    protected function totalRow(array $metals, string $currency, string $label = ''): array
    {
        return $this->row($label === '' ? '' : '<b>'.e($label).'</b>', $metals, $currency, null, total: true);
    }

    /**
     * @param  array<int, string>  $metals  metal type id => cell
     * @return array<string, mixed>
     */
    protected function figureRow(string $label, array $metals, string $currency, ?string $url): array
    {
        return $this->row('<b>'.e($label).'</b>', $metals, $currency, $url);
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
                // a gram column per metal (Gold Balance, Silver Balance …), each that metal's own grams
                ...array_map(
                    fn (int $metal, string $name) => ReportPage::cell(self::metalKey($metal), $name.' Balance')->alignEnd()
                        ->weight(fn (array $record) => $record['total'] ? 'bold' : null),
                    array_keys($this->metals()),
                    $this->metals(),
                ),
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

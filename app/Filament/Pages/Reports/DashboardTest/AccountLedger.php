<?php

namespace App\Filament\Pages\Reports\DashboardTest;

use App\Filament\Resources\Support\LegacyList;
use App\Support\Legacy;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * dashboardtest.php first pane: the ledger of the first account of the visible
 * branch(es) for the date the legacy page hard-coded (17-10-2021), with the
 * previous balance (up to 2021-10-16) and the current balance of the account.
 */
class AccountLedger extends Pane
{
    /** The account the legacy page picked: the first one of the visible branch(es). */
    public static function account(): ?object
    {
        static $account = null;
        static $resolved = false;

        if (! $resolved) {
            $resolved = true;
            $account = branch_scope(DB::table('tbl_account'), 'branch', Legacy::sessionBranch())->orderBy('id', 'asc')->first();
        }

        return $account;
    }

    public static function rows(): array
    {
        $account = self::account();
        $id = (int) ($account->id ?? 0);

        // legacy hard-coded the date
        $fromdate = todbdate('17-10-2021');
        $todate = todbdate('17-10-2021');
        $range = [$fromdate, $todate];

        $abb = fetchcurrencyabb($account->currency ?? 0);
        $rows = [];

        foreach (DB::table('tbl_expense')->whereBetween('date', $range)->where('bank_account', $id)->get() as $rowexpense) {
            $rows[] = self::row($rowexpense->date, 'Expense', $rowexpense->id, 0, (float) $rowexpense->total, $abb);
        }

        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('bank_account', $id)->get() as $row) {
            $debit = 0;
            $credit = 0;
            $type = '';

            if ((int) $row->type == 1) {
                $credit = (float) $row->amount;
                $type = 'Pay';
            } elseif ((int) $row->type == 2) {
                $debit = (float) $row->amount;
                $type = 'Receive';
            }

            $rows[] = self::row($row->date, 'Currency Transaction ('.$type.')', $row->id, $debit, $credit, $abb);
        }

        // legacy precedence: (date between ...) AND from_bank_account=id OR to_bank_account=id
        $banktransfers = DB::table('tbl_bank_transfer')
            ->where(function ($q) use ($range, $id) {
                $q->whereBetween('date', $range)->where('from_bank_account', $id);
            })
            ->orWhere('to_bank_account', $id)
            ->get();

        foreach ($banktransfers as $row) {
            $debit = 0;
            $credit = 0;
            $type = '';

            if ((int) $row->from_bank_account == $id) {
                $credit = (float) $row->amount;
                $type = 'From';
            } elseif ((int) $row->to_bank_account == $id) {
                $debit = (float) $row->to_amount;
                $type = 'To';
            }

            $rows[] = self::row($row->date, 'Bank Transfer ('.$type.')', $row->id, $debit, $credit, $abb);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    protected static function row(?string $date, string $type, int|string $id, float $debit, float $credit, ?string $abb): array
    {
        return [
            'date' => LegacyList::fmtDate($date),
            'type' => e($type),
            'id' => self::bold((string) $id),
            'debit' => self::amount($debit, self::amountAccuracy(), $abb),
            'credit' => self::amount($credit, self::amountAccuracy(), $abb),
        ];
    }

    public function paneColumns(): array
    {
        return [
            self::cell('date', 'Date')->weight('bold')->color('danger'),
            self::cell('type', 'Type'),
            self::cell('id', 'ID'),
            self::cell('debit', 'Currency Debit')->color('success'),
            self::cell('credit', 'Currency Credit')->color('danger'),
        ];
    }

    public function table(Table $table): Table
    {
        $account = self::account();
        $id = (int) ($account->id ?? 0);
        $abb = fetchcurrencyabb($account->currency ?? 0);

        $header = '<b>'.e((string) fetchbranchname($account->branch ?? 0)).'</b> : '.e((string) ($account->name ?? '')).' ('.e((string) $abb).')';
        $previousbalance = fetchaccountbal($id, '', '2021-10-16')[1];
        $balance = fetchaccountbal($id)[1];

        return parent::table($table)
            ->heading(new HtmlString($header))
            ->description(new HtmlString(
                'Previous Balance: '.self::amount($previousbalance, self::amountAccuracy(), $abb)
                .' &nbsp;|&nbsp; Balance: '.self::amount($balance, self::amountAccuracy(), $abb)
            ));
    }
}

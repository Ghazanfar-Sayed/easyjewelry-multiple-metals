<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The Income Debit / Credit documents (App\Support\IncomeDocument) as the reports read them: the rows of
 * a party's statement and the page a report row opens.
 *
 * What the books do with one (TrialBalanceService::incomes(), PartyBalanceService, fetchaccountbals()):
 * Debit party — the party is debited with the total (it owes more, like a sales invoice), each line's
 * income account credited with its subtotal and VAT Payable with its VAT; Credit party — the other way
 * round (income given back, like a sales return).
 */
final class IncomeLedger
{
    /** The panel resource of the documents (it may not be there yet: then the Classic page opens). */
    private const RESOURCE = 'App\\Filament\\Resources\\Incomes\\IncomeResource';

    /**
     * The documents of a party in a date range, oldest first: what PartyBalanceService adds to (Debit
     * party) or takes from (Credit party) its balance, total in the document's currency.
     *
     * @param  array{0: string, 1: string}  $range
     * @return Collection<int, object>
     */
    public static function partyDocuments(int $party, array $range): Collection
    {
        return DB::table(IncomeDocument::MAIN_TABLE)
            ->where('party', $party)
            ->whereBetween('date', $range)
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    /**
     * The lines booked on an income account in a date range (the header's date), oldest first, each with
     * its document's date, direction, party, memo, reference and created_at; subtotal in the document's
     * currency, VAT-free (what fetchaccountbals() moves the account by).
     *
     * @param  array{0: string, 1: string}  $range
     * @return Collection<int, object>
     */
    public static function accountLines(int $account, array $range): Collection
    {
        return DB::table(IncomeDocument::LINES_TABLE.' as l')
            ->join(IncomeDocument::MAIN_TABLE.' as m', 'm.id', '=', 'l.income_id')
            ->where('l.account', $account)
            ->whereBetween('m.date', $range)
            ->orderBy('m.date')
            ->orderBy('l.id')
            ->get([
                'l.id', 'l.income_id', 'l.subtotal', 'l.memo as line_memo',
                'm.date', 'm.direction', 'm.party', 'm.reference', 'm.memo', 'm.created_at',
            ]);
    }

    /** The memo of an account-statement row: the line's own memo, else the document's. */
    public static function lineMemo(object $line): string
    {
        $memo = trim((string) ($line->line_memo ?? ''));

        return $memo !== '' ? $memo : self::reference($line);
    }

    /** "Income Debit" / "Income Credit", the type of a statement row. */
    public static function typeLabel(mixed $direction): string
    {
        return IncomeDocument::isCredit($direction) ? 'Income Credit' : 'Income Debit';
    }

    /** The reference a statement shows: the document's Reference, else its memo. */
    public static function reference(object $document): string
    {
        $reference = trim((string) ($document->reference ?? ''));
        $memo = trim((string) ($document->memo ?? ''));

        return $reference !== '' && $memo !== '' ? $reference.' · '.$memo : ($reference !== '' ? $reference : $memo);
    }

    /** The document's page in the panel (the Incomes resource's View page), else its Classic page. */
    public static function panelUrl(int|string $id): string
    {
        try {
            if (class_exists(self::RESOURCE) && array_key_exists('view', (self::RESOURCE)::getPages())) {
                return (self::RESOURCE)::getUrl('view', ['record' => (int) $id]);
            }
        } catch (Throwable) {
            // the resource is not usable: fall back to the Classic page below
        }

        return self::classicUrl($id);
    }

    /** The Classic view page of the document. */
    public static function classicUrl(int|string $id): string
    {
        return url('/viewincome?id='.(int) $id);
    }
}

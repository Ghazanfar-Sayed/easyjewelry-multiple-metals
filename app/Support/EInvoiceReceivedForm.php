<?php

namespace App\Support;

use App\Services\EInvoice\Inbound\InboundDocument;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing W3, "Create" from a received e-invoice (EInvoiceReceivedUi::prefillFor / linkAfterSave): what the
 * Classic create forms (partials/einvoice-received-banner) and the panel's create pages
 * (App\Filament\Support\CreatesFromReceivedEInvoice) share. Only the header is pre-filled — party, date,
 * supplier / customer ref, due date, currency rate, memo / reason details; the user enters the lines.
 */
class EInvoiceReceivedForm
{
    /** Enter Cheque does not ask for the party, so there is none to choose when the supplier is not in the list. */
    public const CHEQUE_WITHOUT_SUPPLIER = 'The supplier is not in the parties of this branch: add it first (Received e-invoices), or the cheque is saved without its name.';

    /**
     * The party to put on a form of $branch: the received document's party when it is listed in that branch,
     * else its twin there (a party is one row per branch: same TRN, else same name), else null (the user picks it).
     */
    public static function partyForBranch(?int $partyId, int|string|null $branch): ?int
    {
        if ($partyId === null || $partyId <= 0) {
            return null;
        }
        $party = DB::table('tbl_party')->where('id', $partyId)->first(['id', 'branch', 'trn', 'party_name']);
        if ($party === null) {
            return null;
        }
        $branch = (int) $branch;
        if ($branch === 0 || (int) $party->branch === $branch) {
            return (int) $party->id;
        }
        $trn = InboundDocument::digits($party->trn);
        if ($trn !== null) {
            $twin = DB::table('tbl_party')->where('branch', $branch)
                ->whereRaw("replace(replace(replace(coalesce(trn, ''), ' ', ''), '-', ''), '.', '') = ?", [$trn])->orderBy('id')->value('id');
            if ($twin !== null) {
                return (int) $twin;
            }
        }
        $twin = DB::table('tbl_party')->where('branch', $branch)->where('party_name', $party->party_name)->orderBy('id')->value('id');

        return $twin !== null ? (int) $twin : null;
    }

    /**
     * The currency and rate of the form: the party's (the forms' own rule — the currency follows the party), with
     * the received document's rate when the party's currency is the document's foreign currency.
     *
     * @return array{0: ?int, 1: float} [currency id, exchange rate]
     */
    public static function currencyAndRate(?int $partyId, array $prefill): array
    {
        if ($partyId === null) {
            return [$prefill['currency_id'] ?? null, (float) ($prefill['exchangerate'] ?? 1)];
        }
        $balance = fetchpartbal($partyId);
        $currency = isset($balance[3]) ? (int) $balance[3] : null;
        $rate = (float) ($balance[5] ?? 1) ?: 1.0;
        if ($currency !== null && $currency === ($prefill['currency_id'] ?? null) && (float) ($prefill['exchangerate'] ?? 1) > 0
            && (float) $prefill['exchangerate'] !== 1.0) {
            $rate = (float) $prefill['exchangerate'];
        }

        return [$currency, $rate];
    }

    /** dd/mm/yyyy of a Y-m-d date (the Classic forms' date inputs), or ''. */
    public static function classicDate(?string $date): string
    {
        return $date ? date('d/m/Y', strtotime($date)) : '';
    }

    /**
     * After a Classic create form saved $docId: link it to the received document it came from (the einvoice_inbound
     * field), and say so on the redirect when nothing else is said there.
     */
    public static function classicLinked(Request $request, string $type, int $docId, RedirectResponse $redirect): RedirectResponse
    {
        $result = EInvoiceReceivedUi::linkAfterSave($request->input(EInvoiceReceivedUi::PARAM), $type, $docId);
        // a message flashed by this save itself (not one left from the request before) wins
        if ($result !== null && ! in_array('swal', (array) session()->get('_flash.new', []), true)) {
            $redirect->with('swal', ['title' => $result['ok'] ? 'Linked to the received e-invoice' : 'Saved, not linked',
                'text' => $result['message'], 'icon' => $result['ok'] ? 'success' : 'warning']);
        }

        return $redirect;
    }

    /** After a panel create page saved $docId: link it and send a notification. */
    public static function panelLinked(mixed $inboundId, string $type, int $docId): ?array
    {
        $result = EInvoiceReceivedUi::linkAfterSave($inboundId, $type, $docId);
        if ($result !== null) {
            Notification::make()
                ->title($result['ok'] ? 'Linked to the received e-invoice' : 'Saved, not linked to the received e-invoice')
                ->body($result['message'])
                ->status($result['ok'] ? 'success' : 'warning')
                ->send();
        }

        return $result;
    }
}

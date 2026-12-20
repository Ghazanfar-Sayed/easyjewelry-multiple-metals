<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * PORT-ERA ADDITION: the Classic forms that create something, saved once per opened form
 * (App\Support\FormOnce, applied by App\Http\Middleware\EnsureSingleSave).
 *
 * A double click on Save posted the form twice and both posts were saved: two invoices, two
 * receipts, two journals ... Every POST route here gets a one-time token from the layout script on
 * its first submit; a repeat with the same token saves nothing and goes where the first save went.
 *
 * Key: the route path without the leading slash, as Request::path() gives it. Value: what a repeat
 * is told was saved, and the list it goes to while the first save is still running (null = the page
 * it came from, for pop-ups opened from many pages).
 *
 * Edit forms are not here: App\Support\EditGuard already refuses a second save of the same copy.
 */
class FormOnceRules
{
    public const FORMS = [
        // sales
        'createinvoice' => ['The invoice', '/viewinvoices'],
        'createinvoice1' => ['The invoice', '/viewinvoices'],
        'createinvoice2' => ['The invoice', '/viewinvoices'],
        'createinvoicewholesale' => ['The invoice', '/viewinvoices'],
        'entersalesreturn' => ['The sales return', '/viewsalesreturns'],
        'entersalesreturn1' => ['The sales return', '/viewsalesreturns'],
        'entersalesreturn2' => ['The sales return', '/viewsalesreturns'],
        'enterorder' => ['The order', '/vieworders'],

        // purchases
        'enterbill' => ['The bill', '/viewbills'],
        'enterbill1' => ['The bill', '/viewbills'],
        'enterbillwholesale' => ['The bill', '/viewbills'],
        'enterpurchasereturn' => ['The purchase return', '/viewpurchasereturns'],

        // metal
        'entertransactionm' => ['The metal transaction', '/viewtransactionsm'],
        'exchangemetal' => ['The exchange', '/viewexchangesem'],
        'fixmetal' => ['The fixing', '/viewfixings'],
        'openmetal' => ['The opening', '/viewopeningsm'],
        'newstocktaking' => ['The stocktaking', '/viewstocktakings'],
        'barcodeitemsshow' => ['The location change', null],
        'barcodeitemsshow1' => ['The location change', null],

        // money
        'entertransactionc' => ['The transaction', '/viewtransactionsc'],
        'entertransferbt' => ['The bank transfer', '/viewtransfersbt'],
        'enterexpense' => ['The expense', '/viewexpenses'],
        'enterexpense1' => ['The expense', '/viewexpenses'],
        'enterincome' => ['The income document', '/viewincomes'],
        'enterjournal' => ['The journal', '/viewjournals'],
        'enterloan' => ['The loan', '/viewloans'],
        'createscheme' => ['The scheme', '/viewschemes'],
        'schemeparticipantdetail' => ['The participant closing', null],

        // pop-ups that write a transaction
        'modals/modalenterlayaway' => ['The layaway', null],
        'modals/modalenterlayawaypayment' => ['The layaway payment', null],
        'modals/modalenterloanrepayment' => ['The loan repayment', null],
        'modals/modaladdschemepayment' => ['The scheme payment', null],
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // 'modals/modalsalesfixing' => ['The fixing', null],
        'modals/modalopenposition' => ['The position', null],
        'modals/modalcloseposition' => ['The position closing', null],
        'modals/modaltransfermetal' => ['The transfer', null],
        'modals/modaltransfermetalmultiple' => ['The transfer', null],
        'modals/modalchangelocation' => ['The location change', null],
        'modals/modalchecklocation' => ['The location check', null],
        'modals/modalviewdetails' => ['The details', null],

        // pop-ups that add a master record
        'modals/modaladdaccount' => ['The account', null],
        'modals/modaladdbranch' => ['The branch', null],
        'modals/modaladdcurrency' => ['The currency', null],
        'modals/modaladdfield' => ['The field', null],
        'modals/modaladditem' => ['The item', null],
        'modals/modaladditemcategory' => ['The item category', null],
        'modals/modaladdlocation' => ['The location', null],
        'modals/modaladdparty' => ['The party', null],
        'modals/modaladdparty1' => ['The party', null],
        'modals/modaladdpartytype' => ['The party type', null],
        'modals/modaladdreminder' => ['The reminder', null],
        'modals/modaladdsalesman' => ['The salesman', null],
        'modals/modaladdsubaccount' => ['The sub account', null],
        'modals/modaladduser' => ['The user', null],
        'modals/modaladdvatcode' => ['The VAT code', null],
    ];

    /** The rule of this request: [form, label, list], or null when it is not a guarded save. */
    public static function for(Request $request): ?array
    {
        if (! $request->isMethod('post') || $request->ajax()) {
            return null;
        }

        $form = $request->path();
        $rule = self::FORMS[$form] ?? null;

        return $rule === null ? null : [$form, $rule[0], $rule[1]];
    }

    /** The guarded paths, for the layout script. */
    public static function paths(): array
    {
        return array_keys(self::FORMS);
    }
}

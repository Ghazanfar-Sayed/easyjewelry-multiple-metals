<?php

/*
|--------------------------------------------------------------------------
| Stand-alone print pages of the Filament panel
|--------------------------------------------------------------------------
| Plain Blade views (no panel chrome, no CDN library) served under
| /admin/print/*. They are the new-UI URLs for the legacy print files
| (invoice.php, bill.php, voucherc.php ...); the classic /invoice, /bill,
| /voucherc … routes in web.php stay exactly as they are.
|
| Every route is behind the `auth` middleware and repeats the legacy
| branch/role checks inside its controller (App\Http\Controllers\Print).
*/

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\PartyStatement;
use App\Http\Controllers\Print\BillController;
use App\Http\Controllers\Print\FixingHedgeVoucherController;
use App\Http\Controllers\Print\HedgeVoucherController;
use App\Http\Controllers\Print\InvoiceController;
use App\Http\Controllers\Print\InvoiceTemplatePreviewController;
use App\Http\Controllers\Print\ReturnNoteController;
use App\Http\Controllers\Print\VoucherCurrencyController;
use App\Http\Controllers\Print\VoucherMetalController;
use App\Support\Legacy;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'twofactor.setup'])->prefix('admin/print')->name('admin.print.')->group(function () {
    // ---- invoice.php, invoice1.php (?layout=1), invoice2.php (?layout=2), hedgevoucher.php ----
    Route::get('/invoice/{id}/hedge-voucher', [HedgeVoucherController::class, 'show'])
        ->whereNumber('id')->name('invoice.hedge-voucher');
    Route::get('/invoice/{id}', [InvoiceController::class, 'show'])
        ->whereNumber('id')->name('invoice');

    // ---- bill.php, billremovedpart.php, billhedgevoucher.php ----
    Route::get('/bill/{id}/removed-part', [BillController::class, 'removedPart'])
        ->whereNumber('id')->name('bill.removed-part');
    Route::get('/bill/{id}/hedge-voucher', [BillController::class, 'hedgeVoucher'])
        ->whereNumber('id')->name('bill.hedge-voucher');
    Route::get('/bill/{id}', [BillController::class, 'show'])
        ->whereNumber('id')->name('bill');

    // ---- Sales / Purchase Fixing Hedge Voucher (port-era): a fixing, or every fixing of a hedged
    // invoice / bill / opening as one voucher (App\Support\HedgeFixingVoucher) ----
    Route::get('/hedge-voucher/{source}/{id}', [FixingHedgeVoucherController::class, 'show'])
        ->whereIn('source', \App\Support\HedgeFixingVoucher::SOURCES)->whereNumber('id')->name('hedge-fixing-voucher');

    // ---- Metal Sales Return -> (Tax) Credit Note, Metal Purchase Return -> Debit Note ----
    // (replace invoice/{id}?type=2 and bill/{id}?type=2, which now redirect here)
    Route::get('/credit-note/{id}', [ReturnNoteController::class, 'creditNote'])
        ->whereNumber('id')->name('credit-note');
    Route::get('/debit-note/{id}', [ReturnNoteController::class, 'debitNote'])
        ->whereNumber('id')->name('debit-note');

    // ---- voucherc.php, voucherm.php ----
    Route::get('/voucher-currency/{id}', [VoucherCurrencyController::class, 'show'])
        ->whereNumber('id')->name('voucher-currency');
    Route::get('/voucher-metal/{id}', [VoucherMetalController::class, 'show'])
        ->whereNumber('id')->name('voucher-metal');

    // ---- Settings > Invoice Templates: the designer's preview, drawn on sample data ----
    // Parameterless (?doc=retail|wholesale) on purpose: SmokeTest skips any URI containing "{",
    // so this way ej:smoke exercises the whole generic sheet on every run. Reads no invoice and
    // writes nothing - see InvoiceTemplatePreviewController.
    Route::get('/invoice-template', [InvoiceTemplatePreviewController::class, 'show'])
        ->name('invoice-template');
});

// ---- Reports: the statements of app/Filament/Pages/Reports (partystatement.php,
// partystatement1.php, accountstatement.php had no print file of their own — only the
// DataTables / jsPDF export button). Closures on purpose: the figures come straight from the
// report pages' static build() methods, so page and print sheet can never drift apart.
Route::middleware(['auth', 'twofactor.setup'])->prefix('admin/print')->name('admin.print.')->group(function () {
    Route::get('/party-statement/{party}', function (int $party) {
        abort_unless(PartyStatement::canAccess(), 403);

        $data = PartyStatement::build($party, request()->query('fromdate'), request()->query('todate'));
        validatepermission(Legacy::sessionBranch(), $data['branch']);

        // the open tab (?metal=): a metal tab prints that metal's grams, "All metals" the currency
        // ledger and every metal's grams, one metal (no tab bar) the combined grams + amount sheet
        return view('filament.print.party-statement', PartyStatement::printSheet($data, request()->query('metal')));
    })->whereNumber('party')->name('party-statement');

    Route::get('/account-statement/{account}', function (int $account) {
        abort_unless(AccountStatement::canAccess(), 403);

        $data = AccountStatement::build($account, request()->query('fromdate'), request()->query('todate'));
        validatepermission(Legacy::sessionBranch(), $data['branch']);

        return view('filament.print.account-statement', $data);
    })->whereNumber('account')->name('account-statement');
});

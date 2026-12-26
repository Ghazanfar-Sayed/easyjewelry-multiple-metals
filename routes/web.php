<?php

use App\Filament\Pages\Reports\OpeningBalances\PartiesOpeningBalances;
use App\Filament\Pages\Reports\Vat\VatOnSales;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Http\Controllers\Ai;
use App\Http\Controllers\Ajax\AjaxController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\Modals;
use App\Http\Controllers\Pages;
use App\Http\Controllers\SharedAjaxController;
use App\Http\Controllers\WebhookController;
use App\Services\OpeningBalanceReports;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Easy Jewelry routes
|--------------------------------------------------------------------------
| Every legacy file keeps its name: viewitems.php -> GET /viewitems,
| modals/modaladditem.php (POST handler) -> POST /modals/modaladditem,
| ajax/ajaxedit.php -> /ajax/ajaxedit. Old *.php links are redirected below.
*/

// ---- Authentication (index.php, lockscr.php, signout.php) ----
Route::get('/', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
Route::get('/lockscr', [LoginController::class, 'showLockScreen'])->name('lockscr');
Route::post('/lockscr', [LoginController::class, 'unlock'])->name('lockscr.unlock');
Route::get('/signout', [LoginController::class, 'logout'])->name('signout');
// FTA plan F18: the forced password change (password.current sends a user here)
Route::get('/changepassword', [ChangePasswordController::class, 'show'])->middleware('auth')->name('changepassword');
// Two-factor sign-in step (port-era, App\Support\TwoFactor): after the right password
Route::get('/twofactor', [TwoFactorController::class, 'show'])->name('twofactor');
Route::post('/twofactor', [TwoFactorController::class, 'verify'])->name('twofactor.verify');
Route::post('/twofactor/email', [TwoFactorController::class, 'sendEmail'])->name('twofactor.email');
Route::get('/twofactor/cancel', [TwoFactorController::class, 'cancel'])->name('twofactor.cancel');
Route::get('/index', fn () => redirect('/'.(request()->getQueryString() ? '?'.request()->getQueryString() : '')));

// ---- Shopify webhooks (HMAC verified, CSRF exempt) ----
Route::post('/webhooks/shopifyinventory', [WebhookController::class, 'shopifyInventory'])->name('webhooks.shopifyinventory');
Route::post('/webhooks/shopifyproduct', [WebhookController::class, 'shopifyProduct'])->name('webhooks.shopifyproduct');

// twofactor.setup: an admin without two-factor goes to its setup page first (EnsureTwoFactorSetUp)
// password.current: a password an admin gave, or an expired one, is changed first (EnsurePasswordCurrent, FTA plan F18)
Route::middleware(['auth', 'twofactor.setup', 'password.current', 'housekeeping'])->group(function () {

    // ---- Downloads ----
    // FTA plan F23: the user manual (every signed-in user) and the auditor guide (administrators)
    // FTA plan F22: report schedules and reports downloaded now (administrators)
    Route::get('/reportschedules', [Pages\ReportschedulesController::class, 'index'])->name('reportschedules');
    Route::post('/reportschedules', [Pages\ReportschedulesController::class, 'store']);
    // FTA plan F21: system alerts for the administrators
    Route::get('/systemalerts', [Pages\SystemalertsController::class, 'index'])->name('systemalerts');
    Route::post('/systemalerts', [Pages\SystemalertsController::class, 'store']);
    // The home page (every signed-in user; each center icon checks its own permission) and its
    // Insights tab (the widgets, each checking the permission of the page it summarises)
    Route::get('/home', [Pages\HomeController::class, 'index'])->name('home');
    Route::get('/insights', [Pages\HomeController::class, 'insights'])->name('insights');
    Route::get('/insights/widget/{widget}', [Pages\HomeController::class, 'widget'])->where('widget', '[a-z]+')->name('insights.widget');
    // the third tab: the documents due after today, each type checking its own view permission
    Route::get('/postdatedtransactions', [Pages\HomeController::class, 'postDated'])->name('postdatedtransactions');
    Route::get('/help', [Pages\HelpController::class, 'index'])->name('help');
    Route::get('/help/print', [Pages\HelpController::class, 'print'])->name('help.print');
    Route::get('/help/auditor', [Pages\HelpController::class, 'auditor'])->name('help.auditor');
    Route::get('/help/{chapter}', [Pages\HelpController::class, 'chapter'])->where('chapter', '[a-z0-9-]+')->name('help.chapter');
    Route::get('/downloadattachment', [AttachmentController::class, 'download'])->name('downloadattachment');
    Route::get('/downloadbackupnow', [BackupController::class, 'download'])->name('downloadbackupnow');

    // ---- AJAX endpoints (ajax/*.php) ----
    // closing.date: the writers of App\Support\ClosingDateRules need the closing-date password in a closed period
    Route::prefix('ajax')->name('ajax.')->middleware('closing.date')->group(function () {
        Route::post('/ajaxclosingcheck', [AjaxController::class, 'ajaxclosingcheck'])->name('ajaxclosingcheck');
        Route::post('/ajaxadddetailtype', [AjaxController::class, 'ajaxadddetailtype'])->name('ajaxadddetailtype');
        Route::match(['get', 'post'], '/ajaxdelete', [AjaxController::class, 'ajaxdelete'])->name('ajaxdelete');
        Route::post('/ajaxvoid', [AjaxController::class, 'ajaxvoid'])->name('ajaxvoid'); // FTA plan R1.6
        Route::match(['get', 'post'], '/ajaxdeleteattachment', [AjaxController::class, 'ajaxdeleteattachment'])->name('ajaxdeleteattachment');
        Route::match(['get', 'post'], '/ajaxedit', [AjaxController::class, 'ajaxedit'])->name('ajaxedit');
        Route::post('/ajaxeditpresence', [SharedAjaxController::class, 'ajaxeditpresence'])->name('ajaxeditpresence');
        Route::match(['get', 'post'], '/ajaxfetchbarcodedetails', [AjaxController::class, 'ajaxfetchbarcodedetails'])->name('ajaxfetchbarcodedetails');
        Route::get('/ajaxfindbarcodeelsewhere', [AjaxController::class, 'ajaxfindbarcodeelsewhere'])->name('ajaxfindbarcodeelsewhere');
        Route::match(['get', 'post'], '/ajaxgetattachmentpath', [AjaxController::class, 'ajaxgetattachmentpath'])->name('ajaxgetattachmentpath');
        Route::match(['get', 'post'], '/ajaxgetbank', [AjaxController::class, 'ajaxgetbank'])->name('ajaxgetbank');
        Route::match(['get', 'post'], '/ajaxgetbarcodegweight', [AjaxController::class, 'ajaxgetbarcodegweight'])->name('ajaxgetbarcodegweight');
        Route::match(['get', 'post'], '/ajaxgetfields', [AjaxController::class, 'ajaxgetfields'])->name('ajaxgetfields');
        Route::match(['get', 'post'], '/ajaxgetonlineusers', [AjaxController::class, 'ajaxgetonlineusers'])->name('ajaxgetonlineusers');
        Route::match(['get', 'post'], '/ajaxgetpartybal', [AjaxController::class, 'ajaxgetpartybal'])->name('ajaxgetpartybal');
        // New (no legacy file): the Purchase Fixing pages' recalculation (App\Support\PurchaseFixingMath)
        Route::match(['get', 'post'], '/ajaxpurchasefixingcalc', [AjaxController::class, 'ajaxpurchasefixingcalc'])->name('ajaxpurchasefixingcalc');
        Route::get('/ajaxpartymetalbal', [AjaxController::class, 'ajaxpartymetalbal'])->name('ajaxpartymetalbal');
        Route::get('/ajaxchequenumberused', [AjaxController::class, 'ajaxchequenumberused'])->name('ajaxchequenumberused');
        Route::get('/ajaxgetsuppliercredit', [AjaxController::class, 'ajaxgetsuppliercredit'])->name('ajaxgetsuppliercredit');
        Route::match(['get', 'post'], '/ajaxgetpartymetalexchange', [AjaxController::class, 'ajaxgetpartymetalexchange'])->name('ajaxgetpartymetalexchange');
        Route::get('/ajaxreturnoriginaldocuments', [AjaxController::class, 'ajaxreturnoriginaldocuments'])->name('ajaxreturnoriginaldocuments');
        Route::match(['get', 'post'], '/ajaxmetalrate', [AjaxController::class, 'ajaxupdatemetalrate'])->name('ajaxmetalrate');
        Route::match(['get', 'post'], '/ajaxopenloan', [AjaxController::class, 'ajaxopenloan'])->name('ajaxopenloan');
        Route::get('/ajaxsearchtransferitems', [AjaxController::class, 'ajaxsearchtransferitems'])->name('ajaxsearchtransferitems');
        Route::match(['get', 'post'], '/ajaxsetitemlocation', [AjaxController::class, 'ajaxsetitemlocation'])->name('ajaxsetitemlocation');
        Route::match(['get', 'post'], '/ajaxsetorderstatus', [AjaxController::class, 'ajaxsetorderstatus'])->name('ajaxsetorderstatus');
        Route::match(['get', 'post'], '/ajaxsetpartymetalexchange', [AjaxController::class, 'ajaxsetpartymetalexchange'])->name('ajaxsetpartymetalexchange');
        Route::match(['get', 'post'], '/ajaxsetsessions', [AjaxController::class, 'ajaxsetsessions'])->name('ajaxsetsessions');
        Route::match(['get', 'post'], '/ajaxthemecolor', [AjaxController::class, 'ajaxthemecolor'])->name('ajaxthemecolor');
        Route::match(['get', 'post'], '/ajaxupdateactualmetalrate', [SharedAjaxController::class, 'ajaxupdateactualmetalrate'])->name('ajaxupdateactualmetalrate');
        Route::match(['get', 'post'], '/ajaxupdateinvoicememo', [SharedAjaxController::class, 'ajaxupdateinvoicememo'])->name('ajaxupdateinvoicememo');
        Route::match(['get', 'post'], '/ajaxupdatemetalrate', [AjaxController::class, 'ajaxupdatemetalrate'])->name('ajaxupdatemetalrate');
        Route::match(['get', 'post'], '/ajaxupdatekaratrate', [SharedAjaxController::class, 'ajaxupdatekaratrate'])->name('ajaxupdatekaratrate');
        Route::post('/ajaxsynckaratrates', [SharedAjaxController::class, 'ajaxsynckaratrates'])->name('ajaxsynckaratrates');
        Route::match(['get', 'post'], '/ajaxupdateuserinfo', [AjaxController::class, 'ajaxupdateuserinfo'])->name('ajaxupdateuserinfo');
        Route::match(['get', 'post'], '/ajaxusernotes', [AjaxController::class, 'ajaxusernotes'])->name('ajaxusernotes');
        Route::match(['get', 'post'], '/ajaxviewtransactionsc1', [AjaxController::class, 'ajaxviewtransactionsc1'])->name('ajaxviewtransactionsc1');
    });

    // ---- AI Assistant (port-era; App\Http\Controllers\Ai). The JSON / stream endpoints check the
    // page.aiassistant permission themselves (they are not pages, so not behind allowed.url). ----
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::get('/conversations', [Ai\AiChatController::class, 'conversations'])->name('conversations');
        Route::get('/conversations/{id}', [Ai\AiChatController::class, 'show'])->whereNumber('id')->name('conversation');
        Route::post('/conversations/{id}/rename', [Ai\AiChatController::class, 'rename'])->whereNumber('id')->name('rename');
        Route::post('/conversations/{id}/delete', [Ai\AiChatController::class, 'destroy'])->whereNumber('id')->name('delete');
        Route::post('/chat', [Ai\AiChatController::class, 'chat'])->name('chat');
        Route::get('/commands', [Ai\AiChatController::class, 'commands'])->name('commands');
        Route::get('/go', [Ai\AiChatController::class, 'go'])->name('go');
        Route::post('/drafts/{uuid}/discard', [Ai\AiChatController::class, 'discardDraft'])->name('draft.discard');
        Route::post('/reminders/{id}/undo', [Ai\AiChatController::class, 'undoReminder'])->whereNumber('id')->name('reminder.undo');
        Route::post('/files', [Ai\AiChatController::class, 'upload'])->name('file.upload');
        Route::get('/files/{uuid}', [Ai\AiChatController::class, 'file'])->name('file');
        Route::get('/reports/{uuid}', [Ai\AiReportController::class, 'print'])->name('report');
        Route::get('/reports/{uuid}/csv', [Ai\AiReportController::class, 'csv'])->name('report.csv');
        Route::get('/reports/{uuid}/xlsx', [Ai\AiReportController::class, 'xlsx'])->name('report.xlsx');
    });
    // Settings > General "AI Assistant" card (its own form; checks the generalset permission)
    Route::post('/generalset/ai', [Pages\AisettingsController::class, 'store'])->name('generalset.ai');
    // Settings > General > Tax > E-invoicing "Test connection" (e-invoicing W3; checks the generalset permission)
    Route::post('/generalset/einvoicetest', [Pages\GeneralsetController::class, 'einvoiceTest'])->name('generalset.einvoicetest');
    // E-invoicing register (B2): post tax documents from the register or a document's view page (checks einvoice_post itself)
    Route::post('/einvoicepost', [Pages\EinvoicingController::class, 'post'])->name('einvoicepost');
    // ... and send a posted one to the ASP, or check it there (checks einvoice_post itself)
    Route::post('/einvoicesend', [Pages\EinvoicingController::class, 'send'])->name('einvoicesend');

    // ---- Modal form handlers (modals/*.php POST blocks) ----
    // Each modal form needs the role permission listed in Permissions::MODALS.
    Route::prefix('modals')->name('modals.')->middleware(['modal.permission', 'closing.date'])->group(function () {
        Route::post('/modalattachment', [AttachmentController::class, 'upload'])->name('modalattachment');
        Route::post('/modaladdaccount', [Modals\ModaladdaccountController::class, 'store'])->name('modaladdaccount');
        Route::post('/modaladdbranch', [Modals\ModaladdbranchController::class, 'store'])->name('modaladdbranch');
        Route::post('/modaladdcurrency', [Modals\ModaladdcurrencyController::class, 'store'])->name('modaladdcurrency');
        Route::post('/modaladdfield', [Modals\ModaladdfieldController::class, 'store'])->name('modaladdfield');
        Route::post('/modaladditem', [Modals\ModaladditemController::class, 'store'])->name('modaladditem');
        Route::post('/modaladdmetaltype', [Modals\ModaladdmetaltypeController::class, 'store'])->name('modaladdmetaltype');
        Route::post('/modaladditemcategory', [Modals\ModaladditemcategoryController::class, 'store'])->name('modaladditemcategory');
        Route::post('/modaladdvatcode', [Modals\ModaladdvatcodeController::class, 'store'])->name('modaladdvatcode');
        Route::post('/modaladdlocation', [Modals\ModaladdlocationController::class, 'store'])->name('modaladdlocation');
        Route::post('/modaladdparty', [Modals\ModaladdpartyController::class, 'store'])->name('modaladdparty');
        Route::post('/modaladdparty1', [Modals\Modaladdparty1Controller::class, 'store'])->name('modaladdparty1');
        Route::post('/modaladdpartytype', [Modals\ModaladdpartytypeController::class, 'store'])->name('modaladdpartytype');
        Route::post('/modaladdreminder', [Modals\ModaladdreminderController::class, 'store'])->name('modaladdreminder');
        Route::post('/modaleditreminder', [Modals\ModaleditreminderController::class, 'store'])->name('modaleditreminder');
        Route::post('/modaladdsalesman', [Modals\ModaladdsalesmanController::class, 'store'])->name('modaladdsalesman');
        Route::post('/modaladdschemepayment', [Modals\ModaladdschemepaymentController::class, 'store'])->name('modaladdschemepayment');
        Route::post('/modaladdsubaccount', [Modals\ModaladdsubaccountController::class, 'store'])->name('modaladdsubaccount');
        Route::post('/modaladdtoshopify', [Modals\ModaladdtoshopifyController::class, 'store'])->name('modaladdtoshopify');
        Route::post('/modaladduser', [Modals\ModaladduserController::class, 'store'])->name('modaladduser');
        Route::post('/modalchangedisplaypicture', [Modals\ModalchangedisplaypictureController::class, 'store'])->name('modalchangedisplaypicture');
        Route::post('/modalchangelocation', [Modals\ModalchangelocationController::class, 'store'])->name('modalchangelocation');
        Route::post('/modalchangepassword', [Modals\ModalchangepasswordController::class, 'store'])->name('modalchangepassword');
        Route::post('/modalchecklocation', [Modals\ModalchecklocationController::class, 'store'])->name('modalchecklocation');
        Route::post('/modalcloseloan', [Modals\ModalcloseloanController::class, 'store'])->name('modalcloseloan');
        Route::post('/modalcloseposition', [Modals\ModalclosepositionController::class, 'store'])->name('modalcloseposition');
        Route::post('/modaleditaccount', [Modals\ModaleditaccountController::class, 'store'])->name('modaleditaccount');
        Route::post('/modaleditaccountopening', [Modals\ModaleditaccountopeningController::class, 'store'])->name('modaleditaccountopening');
        Route::post('/modaleditbranch', [Modals\ModaleditbranchController::class, 'store'])->name('modaleditbranch');
        Route::post('/modaleditcurrency', [Modals\ModaleditcurrencyController::class, 'store'])->name('modaleditcurrency');
        Route::post('/modaleditfield', [Modals\ModaleditfieldController::class, 'store'])->name('modaleditfield');
        Route::post('/modaledititem', [Modals\ModaledititemController::class, 'store'])->name('modaledititem');
        Route::post('/modaleditmetaltype', [Modals\ModaleditmetaltypeController::class, 'store'])->name('modaleditmetaltype');
        Route::post('/modaledititemcategory', [Modals\ModaledititemcategoryController::class, 'store'])->name('modaledititemcategory');
        Route::post('/modaleditvatcode', [Modals\ModaleditvatcodeController::class, 'store'])->name('modaleditvatcode');
        Route::post('/modaleditlocation', [Modals\ModaleditlocationController::class, 'store'])->name('modaleditlocation');
        Route::post('/modaleditparty', [Modals\ModaleditpartyController::class, 'store'])->name('modaleditparty');
        Route::post('/modaleditpartyopening', [Modals\ModaleditpartyopeningController::class, 'store'])->name('modaleditpartyopening');
        Route::post('/modaleditpartytype', [Modals\ModaleditpartytypeController::class, 'store'])->name('modaleditpartytype');
        Route::post('/modaleditsalesman', [Modals\ModaleditsalesmanController::class, 'store'])->name('modaleditsalesman');
        Route::post('/modaledituser', [Modals\ModaledituserController::class, 'store'])->name('modaledituser');
        Route::post('/modalenterlayaway', [Modals\ModalenterlayawayController::class, 'store'])->name('modalenterlayaway');
        Route::post('/modalenterlayawaypayment', [Modals\ModalenterlayawaypaymentController::class, 'store'])->name('modalenterlayawaypayment');
        Route::post('/modalenterloanrepayment', [Modals\ModalenterloanrepaymentController::class, 'store'])->name('modalenterloanrepayment');
        Route::post('/modalgeneratepassword', [Modals\ModalgeneratepasswordController::class, 'store'])->name('modalgeneratepassword');
        Route::post('/modalopenposition', [Modals\ModalopenpositionController::class, 'store'])->name('modalopenposition');
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // Route::post('/modalsalesfixing', [Modals\ModalsalesfixingController::class, 'store'])->name('modalsalesfixing');
        Route::post('/modaltransfermetal', [Modals\ModaltransfermetalController::class, 'store'])->name('modaltransfermetal');
        Route::post('/modaltransfermetalmultiple', [Modals\ModaltransfermetalmultipleController::class, 'store'])->name('modaltransfermetalmultiple');
        Route::post('/modalviewdetails', [Modals\ModalviewdetailsController::class, 'store'])->name('modalviewdetails');
    });

    // ---- Port-era print (no legacy file): the Sales / Purchase Fixing Hedge Voucher. Not behind
    // allowed.url — the controller checks the print permission of ?source= (fix_metal / invoice / bill /
    // opening .print) and the creator, like every print sheet (App\Support\HedgeFixingVoucher). ----
    Route::get('/fixinghedgevoucher', [Pages\FixinghedgevoucherController::class, 'index'])->name('fixinghedgevoucher');

    // ---- Pages (one controller per legacy *.php file) ----
    Route::middleware(['allowed.url', 'closing.date'])->group(function () {
        Route::get('/accountbalances', [Pages\AccountbalancesController::class, 'index'])->name('accountbalances');
        Route::get('/accountopenings', [Pages\AccountopeningsController::class, 'index'])->name('accountopenings');
        Route::get('/accountstatement', [Pages\AccountstatementController::class, 'index'])->name('accountstatement');
        Route::get('/assetsandliabilities', [Pages\AssetsandliabilitiesController::class, 'index'])->name('assetsandliabilities');
        Route::get('/balancesheet', [Pages\BalancesheetController::class, 'index'])->name('balancesheet');
        Route::get('/balancesheet1', [Pages\Balancesheet1Controller::class, 'index'])->name('balancesheet1');
        Route::get('/barcodeitemsshow', [Pages\BarcodeitemsshowController::class, 'index'])->name('barcodeitemsshow');
        Route::post('/barcodeitemsshow', [Pages\BarcodeitemsshowController::class, 'store']);
        Route::get('/barcodeitemsshow1', [Pages\Barcodeitemsshow1Controller::class, 'index'])->name('barcodeitemsshow1');
        Route::post('/barcodeitemsshow1', [Pages\Barcodeitemsshow1Controller::class, 'store']);
        Route::get('/bill', [Pages\BillController::class, 'index'])->name('bill');
        Route::get('/billhedgevoucher', [Pages\BillhedgevoucherController::class, 'index'])->name('billhedgevoucher');
        Route::get('/billremovedpart', [Pages\BillremovedpartController::class, 'index'])->name('billremovedpart');
        Route::get('/blank', [Pages\BlankController::class, 'index'])->name('blank');
        Route::get('/branch', [Pages\BranchController::class, 'index'])->name('branch');
        Route::get('/changelocationhistory', [Pages\ChangelocationhistoryController::class, 'index'])->name('changelocationhistory');
        Route::get('/changelocationhistorybyinventory', [Pages\ChangelocationhistorybyinventoryController::class, 'index'])->name('changelocationhistorybyinventory');
        Route::get('/chartofaccounts', [Pages\ChartofaccountsController::class, 'index'])->name('chartofaccounts');
        Route::get('/closedloans', [Pages\ClosedloansController::class, 'index'])->name('closedloans');
        Route::get('/closedpositions', [Pages\ClosedpositionsController::class, 'index'])->name('closedpositions');
        Route::get('/companybalancesheet', [Pages\CompanybalancesheetController::class, 'index'])->name('companybalancesheet');
        Route::get('/companybalancesheetreport', [Pages\CompanybalancesheetreportController::class, 'index'])->name('companybalancesheetreport');
        Route::get('/createinvoice', [Pages\CreateinvoiceController::class, 'index'])->name('createinvoice');
        Route::post('/createinvoice', [Pages\CreateinvoiceController::class, 'store']);
        Route::get('/createinvoice1', [Pages\Createinvoice1Controller::class, 'index'])->name('createinvoice1');
        Route::post('/createinvoice1', [Pages\Createinvoice1Controller::class, 'store']);
        Route::get('/createinvoice2', [Pages\Createinvoice2Controller::class, 'index'])->name('createinvoice2');
        Route::post('/createinvoice2', [Pages\Createinvoice2Controller::class, 'store']);
        Route::get('/createinvoicewholesale', [Pages\CreateinvoicewholesaleController::class, 'index'])->name('createinvoicewholesale');
        Route::post('/createinvoicewholesale', [Pages\CreateinvoicewholesaleController::class, 'store']);
        Route::get('/createscheme', [Pages\CreateschemeController::class, 'index'])->name('createscheme');
        Route::post('/createscheme', [Pages\CreateschemeController::class, 'store']);
        Route::get('/dailyreport', [Pages\DailyreportController::class, 'index'])->name('dailyreport');
        Route::get('/dashboard', [Pages\DailyreportController::class, 'index'])->name('dashboard');
        Route::get('/dashboardloan', [Pages\DashboardloanController::class, 'index'])->name('dashboardloan');
        Route::get('/dashboardtest', [Pages\DashboardtestController::class, 'index'])->name('dashboardtest');
        Route::get('/editbill', [Pages\EditbillController::class, 'index'])->name('editbill');
        Route::post('/editbill', [Pages\EditbillController::class, 'store']);
        Route::get('/editbillwholesale', [Pages\EditbillwholesaleController::class, 'index'])->name('editbillwholesale');
        Route::post('/editbillwholesale', [Pages\EditbillwholesaleController::class, 'store']);
        Route::get('/editexchangemetal', [Pages\EditexchangemetalController::class, 'index'])->name('editexchangemetal');
        Route::post('/editexchangemetal', [Pages\EditexchangemetalController::class, 'store']);
        Route::get('/editexpense', [Pages\EditexpenseController::class, 'index'])->name('editexpense');
        Route::post('/editexpense', [Pages\EditexpenseController::class, 'store']);
        Route::get('/editexpense1', [Pages\Editexpense1Controller::class, 'index'])->name('editexpense1');
        Route::post('/editexpense1', [Pages\Editexpense1Controller::class, 'store']);
        Route::get('/editfixing', [Pages\EditfixingController::class, 'index'])->name('editfixing');
        Route::post('/editfixing', [Pages\EditfixingController::class, 'store']);
        Route::get('/editinvoice', [Pages\EditinvoiceController::class, 'index'])->name('editinvoice');
        Route::post('/editinvoice', [Pages\EditinvoiceController::class, 'store']);
        Route::get('/editinvoice1', [Pages\Editinvoice1Controller::class, 'index'])->name('editinvoice1');
        Route::post('/editinvoice1', [Pages\Editinvoice1Controller::class, 'store']);
        Route::get('/editinvoice2', [Pages\Editinvoice2Controller::class, 'index'])->name('editinvoice2');
        Route::post('/editinvoice2', [Pages\Editinvoice2Controller::class, 'store']);
        Route::get('/editjournal', [Pages\EditjournalController::class, 'index'])->name('editjournal');
        Route::post('/editjournal', [Pages\EditjournalController::class, 'store']);
        Route::get('/editloan', [Pages\EditloanController::class, 'index'])->name('editloan');
        Route::post('/editloan', [Pages\EditloanController::class, 'store']);
        Route::get('/editopening', [Pages\EditopeningController::class, 'index'])->name('editopening');
        Route::post('/editopening', [Pages\EditopeningController::class, 'store']);
        Route::get('/editorder', [Pages\EditorderController::class, 'index'])->name('editorder');
        Route::post('/editorder', [Pages\EditorderController::class, 'store']);
        Route::get('/editpurchasefixing', [Pages\EditpurchasefixingController::class, 'index'])->name('editpurchasefixing');
        Route::post('/editpurchasefixing', [Pages\EditpurchasefixingController::class, 'store']);
        Route::get('/editpurchasereturn', [Pages\EditpurchasereturnController::class, 'index'])->name('editpurchasereturn');
        Route::post('/editpurchasereturn', [Pages\EditpurchasereturnController::class, 'store']);
        Route::get('/editsalesreturn', [Pages\EditsalesreturnController::class, 'index'])->name('editsalesreturn');
        Route::post('/editsalesreturn', [Pages\EditsalesreturnController::class, 'store']);
        Route::get('/editstocktaking', [Pages\EditstocktakingController::class, 'index'])->name('editstocktaking');
        Route::post('/editstocktaking', [Pages\EditstocktakingController::class, 'store']);
        Route::get('/edittransactionc', [Pages\EdittransactioncController::class, 'index'])->name('edittransactionc');
        Route::post('/edittransactionc', [Pages\EdittransactioncController::class, 'store']);
        Route::get('/edittransactionm', [Pages\EdittransactionmController::class, 'index'])->name('edittransactionm');
        Route::post('/edittransactionm', [Pages\EdittransactionmController::class, 'store']);
        Route::get('/edittransferbt', [Pages\EdittransferbtController::class, 'index'])->name('edittransferbt');
        Route::post('/edittransferbt', [Pages\EdittransferbtController::class, 'store']);
        Route::get('/enterbill', [Pages\EnterbillController::class, 'index'])->name('enterbill');
        Route::post('/enterbill', [Pages\EnterbillController::class, 'store']);
        Route::get('/enterbill1', [Pages\Enterbill1Controller::class, 'index'])->name('enterbill1');
        Route::post('/enterbill1', [Pages\Enterbill1Controller::class, 'store']);
        Route::get('/enterbillwholesale', [Pages\EnterbillwholesaleController::class, 'index'])->name('enterbillwholesale');
        Route::post('/enterbillwholesale', [Pages\EnterbillwholesaleController::class, 'store']);
        Route::get('/enterexpense', [Pages\EnterexpenseController::class, 'index'])->name('enterexpense');
        Route::post('/enterexpense', [Pages\EnterexpenseController::class, 'store']);
        Route::get('/enterexpense1', [Pages\Enterexpense1Controller::class, 'index'])->name('enterexpense1');
        Route::post('/enterexpense1', [Pages\Enterexpense1Controller::class, 'store']);
        // Income Debit / Credit (port-era, App\Support\IncomeDocument): enter / list / view / edit / print
        Route::get('/enterincome', [Pages\EnterincomeController::class, 'index'])->name('enterincome');
        Route::post('/enterincome', [Pages\EnterincomeController::class, 'store']);
        Route::get('/viewincomes', [Pages\ViewincomesController::class, 'index'])->name('viewincomes');
        Route::get('/viewincome', [Pages\ViewincomeController::class, 'index'])->name('viewincome');
        Route::get('/editincome', [Pages\EditincomeController::class, 'index'])->name('editincome');
        Route::post('/editincome', [Pages\EditincomeController::class, 'store']);
        Route::get('/incomeprint', [Pages\IncomeprintController::class, 'index'])->name('incomeprint');
        Route::get('/enterjournal', [Pages\EnterjournalController::class, 'index'])->name('enterjournal');
        Route::post('/enterjournal', [Pages\EnterjournalController::class, 'store']);
        Route::get('/enterloan', [Pages\EnterloanController::class, 'index'])->name('enterloan');
        Route::post('/enterloan', [Pages\EnterloanController::class, 'store']);
        Route::get('/enterorder', [Pages\EnterorderController::class, 'index'])->name('enterorder');
        Route::post('/enterorder', [Pages\EnterorderController::class, 'store']);
        Route::get('/enterpurchasereturn', [Pages\EnterpurchasereturnController::class, 'index'])->name('enterpurchasereturn');
        Route::post('/enterpurchasereturn', [Pages\EnterpurchasereturnController::class, 'store']);
        Route::get('/entersalesreturn', [Pages\EntersalesreturnController::class, 'index'])->name('entersalesreturn');
        Route::post('/entersalesreturn', [Pages\EntersalesreturnController::class, 'store']);
        Route::get('/entersalesreturn1', [Pages\Entersalesreturn1Controller::class, 'index'])->name('entersalesreturn1');
        Route::post('/entersalesreturn1', [Pages\Entersalesreturn1Controller::class, 'store']);
        Route::get('/entersalesreturn2', [Pages\Entersalesreturn2Controller::class, 'index'])->name('entersalesreturn2');
        Route::post('/entersalesreturn2', [Pages\Entersalesreturn2Controller::class, 'store']);
        Route::get('/entertransactionc', [Pages\EntertransactioncController::class, 'index'])->name('entertransactionc');
        Route::post('/entertransactionc', [Pages\EntertransactioncController::class, 'store']);
        Route::get('/entertransactionm', [Pages\EntertransactionmController::class, 'index'])->name('entertransactionm');
        Route::post('/entertransactionm', [Pages\EntertransactionmController::class, 'store']);
        Route::get('/entertransferbt', [Pages\EntertransferbtController::class, 'index'])->name('entertransferbt');
        Route::post('/entertransferbt', [Pages\EntertransferbtController::class, 'store']);
        Route::get('/exchangemetal', [Pages\ExchangemetalController::class, 'index'])->name('exchangemetal');
        Route::post('/exchangemetal', [Pages\ExchangemetalController::class, 'store']);
        Route::get('/metalrevaluation', [Pages\MetalrevaluationController::class, 'index'])->name('metalrevaluation');
        Route::post('/metalrevaluation', [Pages\MetalrevaluationController::class, 'store']);
        Route::post('/postmetalrevaluation', [Pages\MetalrevaluationController::class, 'post'])->name('postmetalrevaluation');
        Route::get('/metalrevaluationnonbarcode', [Pages\MetalrevaluationnonbarcodeController::class, 'index'])->name('metalrevaluationnonbarcode');
        Route::post('/metalrevaluationnonbarcode', [Pages\MetalrevaluationnonbarcodeController::class, 'store']);
        Route::get('/viewmetalrevaluations', [Pages\ViewmetalrevaluationsController::class, 'index'])->name('viewmetalrevaluations');
        Route::get('/viewmetalrevaluation', [Pages\ViewmetalrevaluationController::class, 'index'])->name('viewmetalrevaluation');
        Route::get('/metalrevaluationreport', [Pages\MetalrevaluationreportController::class, 'index'])->name('metalrevaluationreport');
        Route::get('/fixingreport', [Pages\FixingreportController::class, 'index'])->name('fixingreport');
        Route::get('/fixmetal', [Pages\FixmetalController::class, 'index'])->name('fixmetal');
        Route::post('/fixmetal', [Pages\FixmetalController::class, 'store']);
        // Purchase Fixing voucher (new, WinGold Next inspired; no legacy file)
        Route::get('/purchasefixing', [Pages\PurchasefixingController::class, 'index'])->name('purchasefixing');
        Route::post('/purchasefixing', [Pages\PurchasefixingController::class, 'store']);
        Route::get('/purchasefixingprint', [Pages\PurchasefixingprintController::class, 'index'])->name('purchasefixingprint');
        Route::get('/generalbac', [Pages\GeneralbacController::class, 'index'])->name('generalbac');
        Route::post('/generalbac', [Pages\GeneralbacController::class, 'store']);
        // FTA plan F20: an administrator uploads a backup file / restores a listed backup
        Route::post('/generalbacupload', [Pages\GeneralbacController::class, 'upload'])->name('generalbacupload');
        Route::post('/generalbacrestore', [Pages\GeneralbacController::class, 'restore'])->middleware('throttle:10,1')->name('generalbacrestore');
        // ... and archives a closed year (the panel's "Archive a year")
        Route::post('/generalbacarchive', [Pages\GeneralbacController::class, 'archive'])->middleware('throttle:10,1')->name('generalbacarchive');
        // IP Blocking (port-era, admin only: "ipblocking" is in no role's allowedurls)
        Route::get('/ipblocking', [Pages\IpblockingController::class, 'index'])->name('ipblocking');
        Route::post('/ipblocking', [Pages\IpblockingController::class, 'store']);
        // AI Assistant + AI Usage (port-era pages, no legacy aiassistant.php / aiusage.php)
        Route::get('/aiassistant', [Pages\AiassistantController::class, 'index'])->name('aiassistant');
        Route::get('/aiusage', [Pages\AiusageController::class, 'index'])->name('aiusage');
        Route::get('/aiaudit', [Pages\AiauditController::class, 'index'])->name('aiaudit');
        Route::get('/generalset', [Pages\GeneralsetController::class, 'index'])->name('generalset');
        Route::post('/generalset', [Pages\GeneralsetController::class, 'store']);
        Route::get('/hedgevoucher', [Pages\HedgevoucherController::class, 'index'])->name('hedgevoucher');
        Route::get('/initiatenewinventorylocationsystem', [Pages\InitiatenewinventorylocationsystemController::class, 'index'])->name('initiatenewinventorylocationsystem');
        // Settings > Invoice Templates (port-era page, no legacy invoicetemplate.php).
        Route::get('/invoicetemplate', [Pages\InvoicetemplateController::class, 'index'])->name('invoicetemplate');
        Route::post('/invoicetemplate', [Pages\InvoicetemplateController::class, 'store']);
        Route::get('/invoice', [Pages\InvoiceController::class, 'index'])->name('invoice');
        Route::get('/invoice1', [Pages\Invoice1Controller::class, 'index'])->name('invoice1');
        Route::get('/invoice2', [Pages\Invoice2Controller::class, 'index'])->name('invoice2');
        Route::get('/auditlog', [Pages\AuditlogController::class, 'index'])->name('auditlog');
        // FTA plan F17: settings, parties, users, roles, ... changed, logins (admin only)
        Route::get('/systemauditlog', [Pages\SystemauditlogController::class, 'index'])->name('systemauditlog');
        Route::get('/invoiceaudit', [Pages\InvoiceauditController::class, 'index'])->name('invoiceaudit');
        Route::get('/invoiceauditdetail', [Pages\InvoiceauditdetailController::class, 'index'])->name('invoiceauditdetail');
        Route::get('/salesreturnaudit', [Pages\SalesreturnauditController::class, 'index'])->name('salesreturnaudit');
        Route::get('/salesreturnauditdetail', [Pages\SalesreturnauditdetailController::class, 'index'])->name('salesreturnauditdetail');
        Route::get('/purchasereturnaudit', [Pages\PurchasereturnauditController::class, 'index'])->name('purchasereturnaudit');
        Route::get('/purchasereturnauditdetail', [Pages\PurchasereturnauditdetailController::class, 'index'])->name('purchasereturnauditdetail');
        Route::get('/billaudit', [Pages\BillauditController::class, 'index'])->name('billaudit');
        Route::get('/billauditdetail', [Pages\BillauditdetailController::class, 'index'])->name('billauditdetail');
        Route::get('/exchangemetalaudit', [Pages\ExchangemetalauditController::class, 'index'])->name('exchangemetalaudit');
        Route::get('/exchangemetalauditdetail', [Pages\ExchangemetalauditdetailController::class, 'index'])->name('exchangemetalauditdetail');
        Route::get('/metalrevaluationaudit', [Pages\MetalrevaluationauditController::class, 'index'])->name('metalrevaluationaudit');
        Route::get('/metalrevaluationauditdetail', [Pages\MetalrevaluationauditdetailController::class, 'index'])->name('metalrevaluationauditdetail');
        Route::get('/itemaudit', [Pages\ItemauditController::class, 'index'])->name('itemaudit');
        Route::get('/itemauditdetail', [Pages\ItemauditdetailController::class, 'index'])->name('itemauditdetail');
        Route::get('/fixmetalaudit', [Pages\FixmetalauditController::class, 'index'])->name('fixmetalaudit');
        Route::get('/fixmetalauditdetail', [Pages\FixmetalauditdetailController::class, 'index'])->name('fixmetalauditdetail');
        Route::get('/transactionmetalaudit', [Pages\TransactionmetalauditController::class, 'index'])->name('transactionmetalaudit');
        Route::get('/transactionmetalauditdetail', [Pages\TransactionmetalauditdetailController::class, 'index'])->name('transactionmetalauditdetail');
        Route::get('/transactioncurrencyaudit', [Pages\TransactioncurrencyauditController::class, 'index'])->name('transactioncurrencyaudit');
        Route::get('/transactioncurrencyauditdetail', [Pages\TransactioncurrencyauditdetailController::class, 'index'])->name('transactioncurrencyauditdetail');
        Route::get('/banktransferaudit', [Pages\BanktransferauditController::class, 'index'])->name('banktransferaudit');
        Route::get('/banktransferauditdetail', [Pages\BanktransferauditdetailController::class, 'index'])->name('banktransferauditdetail');
        Route::get('/transfermetalaudit', [Pages\TransfermetalauditController::class, 'index'])->name('transfermetalaudit');
        Route::get('/transfermetalauditdetail', [Pages\TransfermetalauditdetailController::class, 'index'])->name('transfermetalauditdetail');
        Route::get('/locationchangeaudit', [Pages\LocationchangeauditController::class, 'index'])->name('locationchangeaudit');
        Route::get('/locationchangeauditdetail', [Pages\LocationchangeauditdetailController::class, 'index'])->name('locationchangeauditdetail');
        Route::get('/chequeaudit', [Pages\ChequeauditController::class, 'index'])->name('chequeaudit');
        Route::get('/chequeauditdetail', [Pages\ChequeauditdetailController::class, 'index'])->name('chequeauditdetail');
        Route::get('/incomeaudit', [Pages\IncomeauditController::class, 'index'])->name('incomeaudit');
        Route::get('/incomeauditdetail', [Pages\IncomeauditdetailController::class, 'index'])->name('incomeauditdetail');
        Route::get('/journalaudit', [Pages\JournalauditController::class, 'index'])->name('journalaudit');
        Route::get('/journalauditdetail', [Pages\JournalauditdetailController::class, 'index'])->name('journalauditdetail');
        Route::get('/chequeprint', [Pages\ChequeprintController::class, 'index'])->name('chequeprint');
        Route::get('/banktransferprint', [Pages\BanktransferprintController::class, 'index'])->name('banktransferprint');
        Route::get('/journalprint', [Pages\JournalprintController::class, 'index'])->name('journalprint');
        Route::get('/metalopeningaudit', [Pages\MetalopeningauditController::class, 'index'])->name('metalopeningaudit');
        Route::get('/metalopeningauditdetail', [Pages\MetalopeningauditdetailController::class, 'index'])->name('metalopeningauditdetail');
        Route::get('/partyopeningaudit', [Pages\PartyopeningauditController::class, 'index'])->name('partyopeningaudit');
        Route::get('/partyopeningauditdetail', [Pages\PartyopeningauditdetailController::class, 'index'])->name('partyopeningauditdetail');
        Route::get('/accountopeningaudit', [Pages\AccountopeningauditController::class, 'index'])->name('accountopeningaudit');
        Route::get('/accountopeningauditdetail', [Pages\AccountopeningauditdetailController::class, 'index'])->name('accountopeningauditdetail');
        Route::get('/multipletransfermetal', [Pages\MultipletransfermetalController::class, 'index'])->name('multipletransfermetal');
        Route::get('/newstocktaking', [Pages\NewstocktakingController::class, 'index'])->name('newstocktaking');
        Route::post('/newstocktaking', [Pages\NewstocktakingController::class, 'store']);
        Route::get('/openmetal', [Pages\OpenmetalController::class, 'index'])->name('openmetal');
        Route::post('/openmetal', [Pages\OpenmetalController::class, 'store']);
        Route::get('/partybalances', [Pages\PartybalancesController::class, 'index'])->name('partybalances');
        Route::get('/partybalances1', [Pages\Partybalances1Controller::class, 'index'])->name('partybalances1');
        Route::get('/partybalancesbysalesman', [Pages\PartybalancesbysalesmanController::class, 'index'])->name('partybalancesbysalesman');
        Route::get('/partyopenings', [Pages\PartyopeningsController::class, 'index'])->name('partyopenings');
        // Account Center > Openings > Opening Balances (added after the port: the Classic twin of /admin/opening-balances; allowed by Party / Account Openings, EnsureAllowedUrl::ANY_OF)
        Route::get('/openingbalances', [Pages\OpeningbalancesController::class, 'index'])->name('openingbalances');
        Route::post('/openingbalances', [Pages\OpeningbalancesController::class, 'store']);
        // Report Center > Opening Balances (phase 3; allowed by Party / Account Openings, Opening Stock by Open Metal: EnsureAllowedUrl::ANY_OF)
        Route::get('/openingbalancesummary', [Pages\OpeningbalancereportsController::class, 'summary'])->name('openingbalancesummary');
        Route::get('/openingbalancesbyaccount', [Pages\OpeningbalancereportsController::class, 'accounts'])->name('openingbalancesbyaccount');
        Route::get('/partiesopeningbalances', [Pages\OpeningbalancereportsController::class, 'parties'])->name('partiesopeningbalances');
        // the Customer / Vendor Opening Balances of the first version are Parties Opening Balances now (bookmarks)
        Route::get('/customeropeningbalances', [Pages\OpeningbalancereportsController::class, 'oldParties'])->name('customeropeningbalances');
        Route::get('/vendoropeningbalances', [Pages\OpeningbalancereportsController::class, 'oldParties'])->name('vendoropeningbalances');
        Route::get('/openingstock', [Pages\OpeningbalancereportsController::class, 'stock'])->name('openingstock');
        Route::get('/openingbalanceregister', [Pages\OpeningbalancereportsController::class, 'register'])->name('openingbalanceregister');
        Route::get('/partystatement', [Pages\PartystatementController::class, 'index'])->name('partystatement');
        Route::get('/partystatement1', [Pages\Partystatement1Controller::class, 'index'])->name('partystatement1');
        Route::get('/profitandlosssheet', [Pages\ProfitandlosssheetController::class, 'index'])->name('profitandlosssheet');
        Route::get('/tradingprofitandloss', [Pages\TradingprofitandlossController::class, 'index'])->name('tradingprofitandloss');
        Route::get('/trialbalance', [Pages\TrialbalanceController::class, 'index'])->name('trialbalance');
        // FTA plan F14: the General Ledger (opened by the profit and loss permission, like the Trial Balance)
        Route::get('/generalledger', [Pages\GeneralledgerController::class, 'index'])->name('generalledger');
        Route::get('/yearendstatement', [Pages\YearendstatementController::class, 'index'])->name('yearendstatement');
        Route::get('/financialstatements', [Pages\FinancialstatementsController::class, 'index'])->name('financialstatements');
        Route::get('/purchasereportbybranch', [Pages\PurchasereportbybranchController::class, 'index'])->name('purchasereportbybranch');
        Route::get('/purchasereportbybranchdetail', [Pages\PurchasereportbybranchdetailController::class, 'index'])->name('purchasereportbybranchdetail');
        Route::get('/purchasereportbyitem', [Pages\PurchasereportbyitemController::class, 'index'])->name('purchasereportbyitem');
        Route::get('/purchasereportbyitemdetail', [Pages\PurchasereportbyitemdetailController::class, 'index'])->name('purchasereportbyitemdetail');
        Route::get('/purchasereportbyitemsummary', [Pages\PurchasereportbyitemsummaryController::class, 'index'])->name('purchasereportbyitemsummary');
        Route::get('/purchasereportbymonth', [Pages\PurchasereportbymonthController::class, 'index'])->name('purchasereportbymonth');
        Route::get('/purchasereportbyparty', [Pages\PurchasereportbypartyController::class, 'index'])->name('purchasereportbyparty');
        Route::get('/purchasereportbypartydetail', [Pages\PurchasereportbypartydetailController::class, 'index'])->name('purchasereportbypartydetail');
        Route::get('/purchasereportbypurity', [Pages\PurchasereportbypurityController::class, 'index'])->name('purchasereportbypurity');
        Route::get('/purchasereportbypurchaser', [Pages\PurchasereportbypurchaserController::class, 'index'])->name('purchasereportbypurchaser');
        Route::get('/purchasereportbypurchaserdetail', [Pages\PurchasereportbypurchaserdetailController::class, 'index'])->name('purchasereportbypurchaserdetail');
        Route::get('/purchasereportbysupplier', [Pages\PurchasereportbysupplierController::class, 'index'])->name('purchasereportbysupplier');
        Route::get('/purchasereportbysuppliertype', [Pages\PurchasereportbysuppliertypeController::class, 'index'])->name('purchasereportbysuppliertype');
        Route::get('/purchasereportexpensesbysupplier', [Pages\PurchasereportexpensesbysupplierController::class, 'index'])->name('purchasereportexpensesbysupplier');
        Route::get('/purchasereportfixbills', [Pages\PurchasereportfixbillsController::class, 'index'])->name('purchasereportfixbills');
        Route::get('/purchasereportunfixbills', [Pages\PurchasereportunfixbillsController::class, 'index'])->name('purchasereportunfixbills');
        Route::get('/purchasereportfixbarcodes', [Pages\PurchasereportfixbarcodesController::class, 'index'])->name('purchasereportfixbarcodes');
        Route::get('/purchasereportunfixbarcodes', [Pages\PurchasereportunfixbarcodesController::class, 'index'])->name('purchasereportunfixbarcodes');
        Route::get('/purchasereportstockbysupplier', [Pages\PurchasereportstockbysupplierController::class, 'index'])->name('purchasereportstockbysupplier');
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // Route::get('/salesfixing2', [Pages\Salesfixing2Controller::class, 'index'])->name('salesfixing2');
        // Route::get('/salesfixings', [Pages\SalesfixingsController::class, 'index'])->name('salesfixings');
        // Route::get('/salesfixings1', [Pages\Salesfixings1Controller::class, 'index'])->name('salesfixings1');
        // Route::get('/salesfixings3', [Pages\Salesfixings3Controller::class, 'index'])->name('salesfixings3');
        Route::get('/salesreportbybranch', [Pages\SalesreportbybranchController::class, 'index'])->name('salesreportbybranch');
        Route::get('/salesreportbybranchdetail', [Pages\SalesreportbybranchdetailController::class, 'index'])->name('salesreportbybranchdetail');
        Route::get('/salesreportbycustomertype', [Pages\SalesreportbycustomertypeController::class, 'index'])->name('salesreportbycustomertype');
        Route::get('/salesreportbyitem', [Pages\SalesreportbyitemController::class, 'index'])->name('salesreportbyitem');
        Route::get('/salesreportbyitemdetail', [Pages\SalesreportbyitemdetailController::class, 'index'])->name('salesreportbyitemdetail');
        Route::get('/salesreportbyitemsummary', [Pages\SalesreportbyitemsummaryController::class, 'index'])->name('salesreportbyitemsummary');
        Route::get('/salesreportbyparty', [Pages\SalesreportbypartyController::class, 'index'])->name('salesreportbyparty');
        Route::get('/salesreportbymonth', [Pages\SalesreportbymonthController::class, 'index'])->name('salesreportbymonth');
        Route::get('/salesreportbynationality', [Pages\SalesreportbynationalityController::class, 'index'])->name('salesreportbynationality');
        Route::get('/salesreportbypartydetail', [Pages\SalesreportbypartydetailController::class, 'index'])->name('salesreportbypartydetail');
        Route::get('/salesreportbypurity', [Pages\SalesreportbypurityController::class, 'index'])->name('salesreportbypurity');
        Route::get('/salesreportbysalesman', [Pages\SalesreportbysalesmanController::class, 'index'])->name('salesreportbysalesman');
        Route::get('/salesreportbysalesmandetail', [Pages\SalesreportbysalesmandetailController::class, 'index'])->name('salesreportbysalesmandetail');
        Route::get('/salesreportbysupplier', [Pages\SalesreportbysupplierController::class, 'index'])->name('salesreportbysupplier');
        Route::get('/salesreportexpensesbycustomer', [Pages\SalesreportexpensesbycustomerController::class, 'index'])->name('salesreportexpensesbycustomer');
        Route::get('/salesreportfixinvoices', [Pages\SalesreportfixinvoicesController::class, 'index'])->name('salesreportfixinvoices');
        Route::get('/salesreportover55000', [Pages\Salesreportover55000Controller::class, 'index'])->name('salesreportover55000');
        Route::get('/salesreportprofitbycustomer', [Pages\SalesreportprofitbycustomerController::class, 'index'])->name('salesreportprofitbycustomer');
        Route::get('/salesreportrepeatcustomers', [Pages\SalesreportrepeatcustomersController::class, 'index'])->name('salesreportrepeatcustomers');
        Route::get('/salesreportunfixinvoices', [Pages\SalesreportunfixinvoicesController::class, 'index'])->name('salesreportunfixinvoices');
        Route::get('/schemeparticipantdetail', [Pages\SchemeparticipantdetailController::class, 'index'])->name('schemeparticipantdetail');
        Route::post('/schemeparticipantdetail', [Pages\SchemeparticipantdetailController::class, 'store']);
        Route::get('/schemeparticipants', [Pages\SchemeparticipantsController::class, 'index'])->name('schemeparticipants');
        Route::get('/shopifyactive', [Pages\ShopifyactiveController::class, 'index'])->name('shopifyactive');
        Route::get('/shopifydraft', [Pages\ShopifydraftController::class, 'index'])->name('shopifydraft');
        Route::get('/shopifyinvalid', [Pages\ShopifyinvalidController::class, 'index'])->name('shopifyinvalid');
        Route::get('/shopifyinvalid1', [Pages\Shopifyinvalid1Controller::class, 'index'])->name('shopifyinvalid1');
        Route::get('/shopifypricechange', [Pages\ShopifypricechangeController::class, 'index'])->name('shopifypricechange');
        Route::get('/shopifypricechange1', [Pages\Shopifypricechange1Controller::class, 'index'])->name('shopifypricechange1');
        Route::post('/shopifypricechange1', [Pages\Shopifypricechange1Controller::class, 'store']);
        Route::get('/shopifypricechange2', [Pages\Shopifypricechange2Controller::class, 'index'])->name('shopifypricechange2');
        Route::post('/shopifypricechange2', [Pages\Shopifypricechange2Controller::class, 'store']);
        Route::get('/shopifypricechange3', [Pages\Shopifypricechange3Controller::class, 'index'])->name('shopifypricechange3');
        Route::post('/shopifypricechange3', [Pages\Shopifypricechange3Controller::class, 'store']);
        Route::get('/shopifypricechange4', [Pages\Shopifypricechange4Controller::class, 'index'])->name('shopifypricechange4');
        Route::get('/shopifypricecheck', [Pages\ShopifypricecheckController::class, 'index'])->name('shopifypricecheck');
        Route::get('/shopifyproductupdate', [Pages\ShopifyproductupdateController::class, 'index'])->name('shopifyproductupdate');
        Route::get('/shopifyproductupload', [Pages\ShopifyproductuploadController::class, 'index'])->name('shopifyproductupload');
        Route::get('/shopifysold', [Pages\ShopifysoldController::class, 'index'])->name('shopifysold');
        Route::get('/shopifysyncinventory', [Pages\ShopifysyncinventoryController::class, 'index'])->name('shopifysyncinventory');
        Route::get('/shopifytobeadded', [Pages\ShopifytobeaddedController::class, 'index'])->name('shopifytobeadded');
        Route::get('/stockaging', [Pages\StockagingController::class, 'index'])->name('stockaging');
        // Purity Difference: purchases bought at another purity than the item's standard one (allowed by purchasereportbyitem, like the Purchase Report)
        Route::get('/puritydifference', [Pages\PuritydifferenceController::class, 'index'])->name('puritydifference');
        Route::get('/stockledger', [Pages\StockledgerController::class, 'index'])->name('stockledger');
        // Stock Movement: opening, inward, outward and closing grams per karat / category / item (allowed by viewitems, like the Stock Ledger)
        Route::get('/stockmovement', [Pages\StockmovementController::class, 'index'])->name('stockmovement');
        // --- Non-barcode Stock by Purity (feature/nonbarcode-stock-by-purity): its own page permission, page.nonbarcodestockbypurity ---
        Route::get('/nonbarcodestockbypurity', [Pages\NonbarcodestockbypurityController::class, 'index'])->name('nonbarcodestockbypurity');
        // --- end Non-barcode Stock by Purity ---
        // --- Making Cost report (feature/making-cost-report): making of the stock on hand + making purchased (page.makingcostreport)
        Route::get('/makingcostreport', [Pages\MakingcostreportController::class, 'index'])->name('makingcostreport');
        // --- end Making Cost report
        Route::get('/updateopening', [Pages\UpdateopeningController::class, 'index'])->name('updateopening');
        Route::get('/vatreport', [Pages\VatreportController::class, 'index'])->name('vatreport');
        Route::post('/vatreport', [Pages\VatreportController::class, 'store']);
        // FTA plan F12: the VAT 201 return (opened by the vatreport permission, EnsureAllowedUrl alias)
        Route::get('/vatreturn', [Pages\VatreturnController::class, 'index'])->name('vatreturn');
        Route::post('/vatreturn', [Pages\VatreturnController::class, 'store']);
        // FTA plan F13: the VAT return file (.xlsx / .xml)
        Route::get('/vatreturnfile', [Pages\VatreturnController::class, 'file'])->name('vatreturnfile');
        // UAE Corporate Tax (opened by the vatreport permission; posting the provision is for administrators)
        Route::get('/corporatetax', [Pages\CorporatetaxController::class, 'index'])->name('corporatetax');
        Route::post('/corporatetax', [Pages\CorporatetaxController::class, 'store']);
        Route::post('/corporatetaxpost', [Pages\CorporatetaxController::class, 'post'])->name('corporatetaxpost');
        Route::get('/corporatetaxprint', [Pages\CorporatetaxController::class, 'print'])->name('corporatetaxprint');
        // FTA plan F15: the FTA Audit File (FAF, .csv)
        Route::get('/ftaauditfile', [Pages\FtaauditfileController::class, 'index'])->name('ftaauditfile');
        // FTA plan F8: tax debit notes (issued by those who may create invoices, printed by those who may list them)
        Route::get('/debitnote', [Pages\DebitnoteController::class, 'index'])->name('debitnote');
        Route::post('/debitnote', [Pages\DebitnoteController::class, 'store']);
        Route::get('/debitnoteprint', [Pages\DebitnoteController::class, 'print'])->name('debitnoteprint');
        // FTA plan F16: the register of voided invoices, returns and bills
        Route::get('/voideddocuments', [Pages\VoideddocumentsController::class, 'index'])->name('voideddocuments');
        // E-invoicing register (B2): drafts and posted tax documents, Post / Post selected (Pages\EinvoicingController)
        Route::get('/einvoicing', [Pages\EinvoicingController::class, 'index'])->name('einvoicing');
        // E-invoicing W3: received supplier e-invoices (For review / Matched / Ignored, Match / Create / Ignore); the
        // actions need einvoice_inbound (Pages\EinvoicereceivedController)
        Route::get('/einvoicereceived', [Pages\EinvoicereceivedController::class, 'index'])->name('einvoicereceived');
        Route::get('/einvoicereceivedxml', [Pages\EinvoicereceivedController::class, 'xml'])->name('einvoicereceivedxml');
        Route::post('/einvoicereceivedfetch', [Pages\EinvoicereceivedController::class, 'fetch'])->name('einvoicereceivedfetch');
        Route::post('/einvoicereceivedupload', [Pages\EinvoicereceivedController::class, 'upload'])->name('einvoicereceivedupload');
        Route::post('/einvoicereceivedtest', [Pages\EinvoicereceivedController::class, 'test'])->name('einvoicereceivedtest');
        Route::post('/einvoicereceivedmatch', [Pages\EinvoicereceivedController::class, 'match'])->name('einvoicereceivedmatch');
        Route::post('/einvoicereceivedignore', [Pages\EinvoicereceivedController::class, 'ignore'])->name('einvoicereceivedignore');
        Route::post('/einvoicereceivedrestore', [Pages\EinvoicereceivedController::class, 'restore'])->name('einvoicereceivedrestore');
        Route::post('/einvoicereceivedunmatch', [Pages\EinvoicereceivedController::class, 'unmatch'])->name('einvoicereceivedunmatch');
        Route::post('/einvoicereceivedparty', [Pages\EinvoicereceivedController::class, 'party'])->name('einvoicereceivedparty');
        Route::get('/vatreportdetail', [Pages\VatreportdetailController::class, 'index'])->name('vatreportdetail');
        Route::get('/vatreportexpenses', [Pages\VatreportexpensesController::class, 'index'])->name('vatreportexpenses');
        Route::get('/vatreportpaid', [Pages\VatreportpaidController::class, 'index'])->name('vatreportpaid');
        Route::get('/vatreportpurchases', [Pages\VatreportpurchasesController::class, 'index'])->name('vatreportpurchases');
        Route::get('/vatreportpurchasereturns', [Pages\VatreportpurchasereturnsController::class, 'index'])->name('vatreportpurchasereturns');
        Route::get('/vatreportreceived', [Pages\VatreportreceivedController::class, 'index'])->name('vatreportreceived');
        Route::get('/vatreportsales', [Pages\VatreportsalesController::class, 'index'])->name('vatreportsales');
        Route::get('/vatreportsalesreturns', [Pages\VatreportsalesreturnsController::class, 'index'])->name('vatreportsalesreturns');
        Route::get('/vatreportzerorated', [Pages\VatreportzeroratedController::class, 'index'])->name('vatreportzerorated');
        Route::get('/viewaccounts', [Pages\ViewaccountsController::class, 'index'])->name('viewaccounts');
        // FTA plan R1.4: account numbers (system accounts + "Number accounts"), opened by viewaccounts
        Route::get('/accountcodes', [Pages\AccountcodesController::class, 'index'])->name('accountcodes');
        Route::post('/accountcodes', [Pages\AccountcodesController::class, 'store']);
        Route::get('/viewbarcodes', [Pages\ViewbarcodesController::class, 'index'])->name('viewbarcodes');
        Route::get('/barcodehistory', [Pages\BarcodehistoryController::class, 'index'])->name('barcodehistory');
        Route::get('/viewbill', [Pages\ViewbillController::class, 'index'])->name('viewbill');
        // supplier credit applied to a saved bill from its view page (App\Support\SupplierCredit)
        Route::post('/applysuppliercredit', [Pages\ApplysuppliercreditController::class, 'store'])->name('applysuppliercredit');
        Route::get('/viewbills', [Pages\ViewbillsController::class, 'index'])->name('viewbills');
        Route::get('/viewbillwholesale', [Pages\ViewbillwholesaleController::class, 'index'])->name('viewbillwholesale');
        Route::get('/viewbranches', [Pages\ViewbranchesController::class, 'index'])->name('viewbranches');
        Route::get('/viewmetaltypes', [Pages\ViewmetaltypesController::class, 'index'])->name('viewmetaltypes');
        Route::get('/viewchecksbylocation', [Pages\ViewchecksbylocationController::class, 'index'])->name('viewchecksbylocation');
        Route::get('/viewcurrencies', [Pages\ViewcurrenciesController::class, 'index'])->name('viewcurrencies');
        Route::get('/viewexchangemetal', [Pages\ViewexchangemetalController::class, 'index'])->name('viewexchangemetal');
        Route::get('/viewexchangesem', [Pages\ViewexchangesemController::class, 'index'])->name('viewexchangesem');
        Route::get('/viewexpense', [Pages\ViewexpenseController::class, 'index'])->name('viewexpense');
        Route::get('/viewexpense1', [Pages\Viewexpense1Controller::class, 'index'])->name('viewexpense1');
        Route::post('/viewexpense1', [Pages\Viewexpense1Controller::class, 'store']);
        Route::get('/viewexpenses', [Pages\ViewexpensesController::class, 'index'])->name('viewexpenses');
        Route::get('/viewexpenses1', [Pages\Viewexpenses1Controller::class, 'index'])->name('viewexpenses1');
        Route::get('/viewfields', [Pages\ViewfieldsController::class, 'index'])->name('viewfields');
        Route::get('/viewfixing', [Pages\ViewfixingController::class, 'index'])->name('viewfixing');
        Route::get('/viewfixings', [Pages\ViewfixingsController::class, 'index'])->name('viewfixings');
        Route::get('/viewpurchasefixing', [Pages\ViewpurchasefixingController::class, 'index'])->name('viewpurchasefixing');
        Route::get('/viewpurchasefixings', [Pages\ViewpurchasefixingsController::class, 'index'])->name('viewpurchasefixings');
        Route::get('/viewinvoice', [Pages\ViewinvoiceController::class, 'index'])->name('viewinvoice');
        Route::get('/viewinvoice1', [Pages\Viewinvoice1Controller::class, 'index'])->name('viewinvoice1');
        Route::get('/viewinvoices', [Pages\ViewinvoicesController::class, 'index'])->name('viewinvoices');
        Route::get('/viewitemcategories', [Pages\ViewitemcategoriesController::class, 'index'])->name('viewitemcategories');
        Route::get('/viewvatcodes', [Pages\ViewvatcodesController::class, 'index'])->name('viewvatcodes');
        Route::get('/viewitems', [Pages\ViewitemsController::class, 'index'])->name('viewitems');
        Route::get('/viewitemsbylocation', [Pages\ViewitemsbylocationController::class, 'index'])->name('viewitemsbylocation');
        Route::get('/viewjournal', [Pages\ViewjournalController::class, 'index'])->name('viewjournal');
        Route::get('/viewjournals', [Pages\ViewjournalsController::class, 'index'])->name('viewjournals');
        Route::get('/viewlayawaypayments', [Pages\ViewlayawaypaymentsController::class, 'index'])->name('viewlayawaypayments');
        Route::get('/viewlayaways', [Pages\ViewlayawaysController::class, 'index'])->name('viewlayaways');
        Route::get('/viewloanrepayments', [Pages\ViewloanrepaymentsController::class, 'index'])->name('viewloanrepayments');
        Route::get('/viewloans', [Pages\ViewloansController::class, 'index'])->name('viewloans');
        Route::get('/viewlocations', [Pages\ViewlocationsController::class, 'index'])->name('viewlocations');
        Route::get('/viewlocations1', [Pages\Viewlocations1Controller::class, 'index'])->name('viewlocations1');
        Route::get('/viewnonbarcodes', [Pages\ViewnonbarcodesController::class, 'index'])->name('viewnonbarcodes');
        Route::get('/viewopening', [Pages\ViewopeningController::class, 'index'])->name('viewopening');
        Route::get('/viewopeningsm', [Pages\ViewopeningsmController::class, 'index'])->name('viewopeningsm');
        Route::get('/vieworders', [Pages\ViewordersController::class, 'index'])->name('vieworders');
        Route::get('/viewparties', [Pages\ViewpartiesController::class, 'index'])->name('viewparties');
        Route::get('/transactionsearch', [Pages\TransactionsearchController::class, 'index'])->name('transactionsearch');
        Route::get('/viewpartytypes', [Pages\ViewpartytypesController::class, 'index'])->name('viewpartytypes');
        Route::get('/viewpositions', [Pages\ViewpositionsController::class, 'index'])->name('viewpositions');
        Route::get('/viewpurchasereturn', [Pages\ViewpurchasereturnController::class, 'index'])->name('viewpurchasereturn');
        Route::get('/viewpurchasereturns', [Pages\ViewpurchasereturnsController::class, 'index'])->name('viewpurchasereturns');
        Route::get('/viewreminders', [Pages\ViewremindersController::class, 'index'])->name('viewreminders');
        Route::get('/viewsalesreturn', [Pages\ViewsalesreturnController::class, 'index'])->name('viewsalesreturn');
        Route::get('/viewsalesmen', [Pages\ViewsalesmenController::class, 'index'])->name('viewsalesmen');
        Route::get('/viewsalesreturns', [Pages\ViewsalesreturnsController::class, 'index'])->name('viewsalesreturns');
        Route::get('/viewschemes', [Pages\ViewschemesController::class, 'index'])->name('viewschemes');
        Route::get('/viewstocktaking', [Pages\ViewstocktakingController::class, 'index'])->name('viewstocktaking');
        Route::get('/viewstocktakings', [Pages\ViewstocktakingsController::class, 'index'])->name('viewstocktakings');
        Route::get('/viewtransactionc', [Pages\ViewtransactioncController::class, 'index'])->name('viewtransactionc');
        Route::get('/viewtransactionm', [Pages\ViewtransactionmController::class, 'index'])->name('viewtransactionm');
        Route::get('/viewtransactionsc', [Pages\ViewtransactionscController::class, 'index'])->name('viewtransactionsc');
        Route::get('/viewtransactionsc1', [Pages\Viewtransactionsc1Controller::class, 'index'])->name('viewtransactionsc1');
        Route::get('/viewtransactionsm', [Pages\ViewtransactionsmController::class, 'index'])->name('viewtransactionsm');
        Route::get('/viewtransferbt', [Pages\ViewtransferbtController::class, 'index'])->name('viewtransferbt');
        Route::get('/viewtransfersbt', [Pages\ViewtransfersbtController::class, 'index'])->name('viewtransfersbt');
        Route::get('/viewtransfersmt', [Pages\ViewtransfersmtController::class, 'index'])->name('viewtransfersmt');
        Route::get('/viewusers', [Pages\ViewusersController::class, 'index'])->name('viewusers');
        // Users > Roles (admin only; not offered as a page permission, see Permissions::ADMIN_ONLY_PAGES)
        Route::get('/viewroles', [Pages\ViewrolesController::class, 'index'])->name('viewroles');
        Route::post('/viewroles', [Pages\ViewrolesController::class, 'store']);
        Route::get('/editrole', [Pages\EditroleController::class, 'index'])->name('editrole');
        Route::post('/editrole', [Pages\EditroleController::class, 'store']);
        Route::get('/voucherc', [Pages\VouchercController::class, 'index'])->name('voucherc');
        Route::get('/voucherm', [Pages\VouchermController::class, 'index'])->name('voucherm');
    });
});

// The tabbed VAT Registers page became one page per register under "VAT Reports" (bookmarks).
Route::get('/admin/reports/vat-registers', fn () => redirect(
    VatRegisterPage::urlFor((string) request()->query('tab', 'sales'), (array) request()->query('filters', []))
        ?? VatOnSales::getUrl()
));

// Opening Balances: the Customer / Vendor Opening Balances reports became Parties Opening Balances (bookmarks).
Route::get('/admin/{report}', fn () => redirect(PartiesOpeningBalances::getUrl(request()->query()), 301))
    ->whereIn('report', OpeningBalanceReports::OLD_SLUGS);

// ---- Legacy *.php URLs (bookmarks, old links) ----
Route::any('/ajax/{name}.php', fn (string $name) => redirect('/ajax/'.$name.(request()->getQueryString() ? '?'.request()->getQueryString() : '')));
Route::any('/{page}.php', fn (string $page) => redirect('/'.($page === 'index' ? '' : $page).(request()->getQueryString() ? '?'.request()->getQueryString() : '')))
    ->where('page', '[a-z0-9]+');

require __DIR__.'/filament-print.php';
// the panel's own downloads (/admin/download/*) and background calls (/admin/ajax/*)
require __DIR__.'/filament-downloads.php';

<?php

/*
|--------------------------------------------------------------------------
| The Filament panel's own downloads and background calls
|--------------------------------------------------------------------------
| Twins of Classic routes the panel used to call, so /admin keeps working with the Classic UI
| switched off. Same code (App\Support\FileDownloads, BackupController, SharedAjaxController),
| same checks: the Classic route's page permission through EnsureLegacyPageAllowed (403 instead of
| the Classic redirect to "/"), the rest inside the controller. The Classic routes in web.php stay.
*/

use App\Http\Controllers\BackupController;
use App\Http\Controllers\Panel\DownloadController;
use App\Http\Controllers\SharedAjaxController;
use App\Http\Middleware\EnsureLegacyPageAllowed;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'twofactor.setup'])->prefix('admin/download')->name('admin.download.')->group(function () {
    // Classic /auditlog?export=csv, /systemauditlog?export=csv (administrators; same query string)
    Route::get('/audit-log', [DownloadController::class, 'auditLog'])
        ->middleware(EnsureLegacyPageAllowed::class.':auditlog')->name('audit-log');
    Route::get('/system-audit-log', [DownloadController::class, 'systemAuditLog'])
        ->middleware(EnsureLegacyPageAllowed::class.':systemauditlog')->name('system-audit-log');
    // Classic /vatreturnfile?year=&period=&format=
    Route::get('/vat-return-file', [DownloadController::class, 'vatReturnFile'])
        ->middleware(EnsureLegacyPageAllowed::class.':vatreturnfile')->name('vat-return-file');
    // Classic /ftaauditfile?fromdate=&todate=&download=1 (keeps the stored copy + its SHA-256)
    Route::get('/fta-audit-file', [DownloadController::class, 'ftaAuditFile'])
        ->middleware(EnsureLegacyPageAllowed::class.':ftaauditfile')->name('fta-audit-file');
    // Classic /einvoicereceivedxml?id=
    Route::get('/received-e-invoice/{id}', [DownloadController::class, 'receivedEInvoiceXml'])
        ->middleware(EnsureLegacyPageAllowed::class.':einvoicereceivedxml')->whereNumber('id')->name('received-e-invoice');
    // Classic /downloadbackupnow (?id= one from the register, else a new manual backup; BackupController checks generalbac)
    Route::get('/backup', [BackupController::class, 'download'])->name('backup');
});

// Classic /ajax/<name>: the edit-conflict heartbeat of every panel edit page, the topbar rate bar and
// the memo box of the panel invoice print sheet (every signed-in user, like Classic)
Route::middleware(['auth', 'twofactor.setup'])->prefix('admin/ajax')->name('admin.ajax.')->group(function () {
    Route::post('/ajaxeditpresence', [SharedAjaxController::class, 'ajaxeditpresence'])->name('ajaxeditpresence');
    Route::post('/ajaxupdatekaratrate', [SharedAjaxController::class, 'ajaxupdatekaratrate'])->name('ajaxupdatekaratrate');
    Route::post('/ajaxupdateactualmetalrate', [SharedAjaxController::class, 'ajaxupdateactualmetalrate'])->name('ajaxupdateactualmetalrate');
    Route::post('/ajaxsynckaratrates', [SharedAjaxController::class, 'ajaxsynckaratrates'])->name('ajaxsynckaratrates');
    Route::post('/ajaxupdateinvoicememo', [SharedAjaxController::class, 'ajaxupdateinvoicememo'])->name('ajaxupdateinvoicememo');
});

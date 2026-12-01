<?php

namespace App\Http\Controllers\Print;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PanelLink;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base class of the stand-alone print pages served under /admin/print/*.
 *
 * They are the Filament-era URLs for the legacy print files (invoice.php,
 * bill.php, voucherc.php ...). The data logic is a copy of the ported classic
 * controllers in app/Http/Controllers/Pages (deliberately duplicated so the
 * classic pages stay untouched); only the Blade views differ: the print views
 * under resources/views/print are self-contained (plain CSS, no CDN library)
 * and carry a small non-printing toolbar instead of the legacy icon buttons.
 */
abstract class PrintController extends Controller
{
    /**
     * Who may open a print sheet. The legacy guard of every print file was
     *
     *   if ($role != 1) {
     *       if (!in_array('invoice.php', $allowedurls) || $userid != $row->salesman) { header('location: /'); }
     *   }
     *
     * (only tbl_invoice has a salesman column, so non-admins could print nothing else). Now: role 1,
     * or a role with the print permission of the document type ("invoice.print", "bill.print" ...)
     * that is the document's creator (an invoice's salesman is a tbl_salesman id, not a user) - any
     * document with the "documents of all users" permission.
     */
    protected function guard(string $permission, ?object $row): void
    {
        if (Legacy::role() == 1) {
            return;
        }

        $owner = $row->creator ?? null;

        if (! LegacyAccess::can($permission) || (Legacy::userId() != $owner && ! Legacy::seesAllUsers())) {
            throw new HttpResponseException(redirect(PanelLink::home()));
        }
    }

    /** Legacy invoiceterm -> payment method label (invoice.php / invoice1.php / invoice2.php). */
    protected function invoiceMethod(?object $row): string
    {
        return match ((int) ($row->invoiceterm ?? 1)) {
            2 => 'Credit/Debit Card',
            3 => 'Zelle',
            4 => 'Cheque',
            5 => 'Bank Wire',
            default => 'Cash',
        };
    }

    /** Legacy billterm/invoiceterm -> printed due date (bill.php, hedgevoucher.php, billhedgevoucher.php), in the print calendar. */
    protected function dueDate(string $date, int|string|null $term): string
    {
        return match ((int) $term) {
            2 => pdate(strtotime($date.' + 3 days'), 'd/M/Y'),
            3 => pdate(strtotime($date.' + 7 days'), 'd/M/Y'),
            4 => pdate(strtotime($date.' + 15 days'), 'd/M/Y'),
            5 => pdate(strtotime($date.' + 21 days'), 'd/M/Y'),
            6 => pdate(strtotime($date.' + 30 days'), 'd/M/Y'),
            default => pdate(strtotime($date), 'd/M/Y'),
        };
    }

    /** Legacy branch -> stamp image in public/assets (logo.png / logo1.png); the views print it through stampurl(), which prefers the uploaded Settings > General stamp. */
    protected function stampPath(int|string|null $branch, bool $includeBranch4 = true): string
    {
        if ((int) $branch === 1) {
            return 'logo';
        }

        if (in_array((int) $branch, $includeBranch4 ? [2, 3, 4] : [2, 3], true)) {
            return 'logo1';
        }

        return '';
    }
}

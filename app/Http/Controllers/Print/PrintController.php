<?php

namespace App\Http\Controllers\Print;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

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
     * tbl_role.allowedurls of the current role as a trimmed array, or null for
     * the admin role (legacy: the whole block was skipped when $role == 1).
     */
    protected function allowedUrls(): ?array
    {
        if (Legacy::role() == 1) {
            return null;
        }

        $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();

        return array_map('trim', explode(',', (string) ($rowrole->allowedurls ?? '')));
    }

    /**
     * The legacy guard of every print file:
     *
     *   if ($role != 1) {
     *       if (!in_array('<page>.php', $allowedurls) || $userid != $row->salesman) { header('location: /'); }
     *   }
     *
     * Returns the allowed url list (null for admin) so the caller can repeat
     * the legacy audit condition verbatim.
     */
    protected function guard(string $legacyPage, ?object $row): ?array
    {
        $allowedurls = $this->allowedUrls();

        if ($allowedurls !== null
            && (! in_array($legacyPage, $allowedurls) || Legacy::userId() != ($row->salesman ?? null))) {
            throw new HttpResponseException(redirect('/'));
        }

        return $allowedurls;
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

    /** Legacy billterm/invoiceterm -> due date (bill.php, hedgevoucher.php, billhedgevoucher.php). */
    protected function dueDate(string $date, int|string|null $term): string
    {
        return match ((int) $term) {
            2 => date('d/M/Y', strtotime($date.' + 3 days')),
            3 => date('d/M/Y', strtotime($date.' + 7 days')),
            4 => date('d/M/Y', strtotime($date.' + 15 days')),
            5 => date('d/M/Y', strtotime($date.' + 21 days')),
            6 => date('d/M/Y', strtotime($date.' + 30 days')),
            default => date('d/M/Y', strtotime($date)),
        };
    }

    /** Legacy branch -> stamp image in public/assets (logo.png / logo1.png). */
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

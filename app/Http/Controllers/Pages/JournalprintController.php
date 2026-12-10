<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Services\JournalEntryService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PrintLocale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /journalprint?id= — the printable journal voucher of a whole entry (port-era addition:
 * the legacy app had no journal print). ?id= may be any row of the entry, exactly like
 * /viewjournal (JournalEntryService::load()). Same sheet and same figures from the panel's
 * /admin/print/journal/{id} (Print\JournalController): both render print.partials.journal-voucher
 * with data().
 *
 * Who may print (like every print sheet, Print\PrintController::guard): role 1, or a role with
 * journal.print that is the entry's creator — any user with "documents of all users". The route's
 * allowed.url middleware asks journalprint.php of non-admins (granted by journal.print), and the
 * branch scoping of viewjournal.php is reproduced with validatepermission().
 */
class JournalprintController extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');

        if ($id === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $entry = app(JournalEntryService::class)->load((int) $id);
        abort_if($entry === null, 404);

        // a branch user prints the journals of their branch only (as /viewjournal)
        validatepermission(Legacy::sessionBranch(), $entry['branch']);

        if (Legacy::role() != 1 && (! LegacyAccess::can('journal.print') || (Legacy::userId() !== $entry['creator'] && ! Legacy::seesAllUsers()))) {
            throw new HttpResponseException(redirect('/'));
        }

        recordJournalAudit($entry['entry_no'], 'Printed', Legacy::userId());

        return view('pages.journalprint', self::data($entry));
    }

    /** The sheet's data — shared with the panel's /admin/print/journal/{id} (Print\JournalController). */
    public static function data(array $entry): array
    {
        $accuracy = (int) cfg('amount_accuracy');

        return [
            'entry' => $entry,
            'money' => fn ($v) => number_format((float) $v, $accuracy),
            'rate' => rtrim(rtrim(number_format((float) $entry['exchangerate'], TransactionMath::exchangeRateAccuracy()), '0'), '.'),
            'difference' => round(abs($entry['total_debit'] - $entry['total_credit']), $accuracy),
            'baseCurrency' => (string) fetchcurrencyabb(1),
            'rowbranch' => DB::table('tbl_branch')->where('id', $entry['branch'])->first(),
            'amountinwords' => ucfirst((string) PrintLocale::spellout()->format((float) $entry['total_debit'])),
        ];
    }
}

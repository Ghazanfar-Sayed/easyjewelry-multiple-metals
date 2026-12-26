<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Pages\Openings\OpeningBalances as Screen;
use App\Filament\Resources\Accounts\Actions\AccountOpeningAction;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Support\BillMath;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\ExchangeMath;
use App\Http\Middleware\EnsureAllowedUrl;
use App\Models\Account;
use App\Models\Opening;
use App\Models\Party;
use App\Services\Deletion\LegacyDeleter;
use App\Services\OpeningBalanceReports;
use App\Services\OpeningBalances as Register;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use App\Support\FormOnce;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\OpeningPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Account Center > Openings > Opening Balances (added after the port, no legacy file): the Classic twin of
 * the Filament page App\Filament\Pages\Openings\OpeningBalances (/admin/opening-balances), the QuickBooks
 * "Opening Balances" screen over the openings the app already keeps.
 *
 * The Filament page object is the single home of the rules: this controller fills one with the request
 * (Settings + what was typed) and calls the very methods the panel calls, so both UIs read the same rows
 * and save through the same code:
 *
 *   Accounts           Screen::postAccounts()  → AccountOpeningAction::save() / PartyOpeningAction::save()
 *   Parties            Screen::postParties()   → PartyOpeningAction::save() (every party type; ?tab=customers /
 *                      ?tab=vendors of the first version redirect to ?tab=parties)
 *   Stock              Screen::postStock()     → OpeningForm::validate(isNew) + closing date + CreateOpening::store(),
 *                      with the tab's Fix / Unfix, Hedge and Rate (Ounce) (App\Support\OpeningPricing)
 *   Delete             the panel's Delete: a party / account opening set to zero through its save, a metal
 *                      opening deleted by LegacyDeleter type 14; the reason kept by Register::keepReason()
 *
 * (one transaction, only the rows that change, one audit row each, refused while another user edits the
 * opening). The panel's notifications become the Classic SweetAlert. Figures: App\Services\OpeningBalances.
 *
 * Every tab is on the page (switched in the browser, so what is typed on one tab stays while another is
 * looked at); a post sends the typed rows of one tab, the rows typed on the other tabs come back. A post is
 * saved once per opened form (App\Support\FormOnce). Opened by Party Openings or Account Openings
 * (EnsureAllowedUrl::ANY_OF); the tabs and the saving follow the panel's permission checks.
 */
class OpeningbalancesController extends PageController
{
    /** The grid tabs and the request key holding what was typed on each. */
    public const INPUTS = [
        'accounts' => 'accountInputs',
        'parties' => 'partyInputs',
        'stock' => 'stockInputs',
    ];

    /** FormOnce: the name of this page's form. */
    private const FORM = 'openingbalances';

    public function index(Request $request)
    {
        $this->authorizePage();

        // the Customers / Vendors tabs of the first version are the Parties tab (bookmarks, old links)
        $old = Screen::OLD_TABS[(string) $request->query('tab')] ?? null;
        if ($old !== null) {
            return redirect(url('/openingbalances').'?'.http_build_query(['tab' => $old] + $request->query()), 301);
        }

        $screen = $this->screen($request);
        $this->fill($screen, (array) $request->old());

        if ($request->filled('view')) {
            return $this->viewOpening($screen, (string) $request->query('view'));
        }

        return view('pages.openingbalances', $this->data($screen, $request));
    }

    public function store(Request $request)
    {
        $this->authorizePage();

        return match ((string) $request->input('do')) {
            'preview' => $this->preview($request),
            'delete' => $this->delete($request),
            default => $this->post($request),
        };
    }

    // ------------------------------------------------------------------ the page

    private function authorizePage(): void
    {
        abort_unless(Screen::canAccess(), 403);
    }

    /** The panel's page object with the request's Settings (branch, Opening date, shareholder, tab, search). */
    private function screen(Request $request): Screen
    {
        $screen = (new Screen)->classicLook();
        $screen->tab = (string) $request->input('tab', 'dashboard');
        $branch = $request->input('branch');
        $screen->branch = is_numeric($branch) ? (int) $branch : null;
        $screen->mount();

        $date = trim((string) $request->input('date', ''));
        if ($date !== '' && ($request->isMethod('post') || \DateTime::createFromFormat('Y-m-d', $date) !== false)) {
            $screen->date = $date;
        }
        $shareholder = $request->input('shareholder');
        if (is_numeric($shareholder) && (int) $shareholder > 0) {
            $screen->shareholder = (int) $shareholder;
        }
        $screen->search = trim((string) $request->input('search', ''));

        return $screen;
    }

    /** What was typed: the panel's accountInputs / partyInputs / stockInputs. */
    private function fill(Screen $screen, array $input): void
    {
        $screen->accountInputs = $this->typed($input['accountInputs'] ?? []);
        $screen->partyInputs = $this->typed($input['partyInputs'] ?? []);
        $screen->stockInputs = $this->typed($input['stockInputs'] ?? []);

        // the Stock tab's Fix / Unfix, Hedge and Rate (Ounce) (App\Support\OpeningPricing);
        // not sent = the panel's defaults (Unfix, W/O Hedge, today's gold rate)
        if (array_key_exists('stockType', $input)) {
            $screen->stockType = OpeningPricing::type($input['stockType']);
            $screen->stockHedge = OpeningPricing::hedge($screen->stockType, $input['stockHedge'] ?? OpeningPricing::NO_HEDGE);
        }
        if (array_key_exists('stockRate', $input) && is_scalar($input['stockRate'])) {
            $screen->stockRate = trim((string) $input['stockRate']);
        }
    }

    /** The Stock tab's Rate (g): AED per pure gram of the Rate (Ounce), as the panel shows it. */
    private function gramRate(Screen $screen): string
    {
        return number_format(BillMath::gramRateFromOzRate($screen->stockRate, cfg('usd_aed_rate')), (int) cfg('exchange_rate_accuracy', 4));
    }

    /** row key => [field => text], scalars only. */
    private function typed(mixed $rows): array
    {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $key => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            foreach ($fields as $field => $value) {
                if (is_scalar($value)) {
                    $out[$key][$field] = (string) $value;
                }
            }
        }

        return $out;
    }

    /** This page with the Settings kept, on a tab. */
    private function url(Screen $screen, string $tab): string
    {
        return url('/openingbalances').'?'.http_build_query(array_filter([
            'tab' => $tab,
            'branch' => $screen->branch,
            'date' => $screen->date,
            'shareholder' => $screen->shareholder,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    private function data(Screen $screen, Request $request): array
    {
        $svc = $screen->service();
        $entries = $svc->entries();
        $audit = $svc->audit();

        $tabs = Screen::TABS;
        $tabs['posted'] = 'Posted openings ('.count($entries).')';

        $parties = Screen::canParties() ? $screen->partyRows() : ['rows' => [], 'total' => 0];
        $stock = Screen::canStock() ? $screen->stockGroups() : [];

        $posted = [];
        foreach ($entries as $e) {
            $row = ['edit' => null, 'editTip' => null, 'remove' => $screen->canRemove($e), 'block' => null, 'password' => null];
            if ($row['remove']) {
                $row['block'] = $screen->removeBlock($e);
            }
            if ($e['kind'] === Register::METAL) {
                $opening = Opening::query()->find($e['id']);
                if ($opening && OpeningResource::permits('edit') && ! OpeningsTable::editLocked($opening)) {
                    $row['edit'] = url('/editopening?id='.$e['id']);
                } else {
                    $row['editTip'] = ($opening ? OpeningsTable::lockedTip($opening) : null) ?? 'You may not edit metal openings';
                }
                if ($row['remove'] && $row['block'] === null) {
                    $row['password'] = $this->deletePassword($e['id']);
                }
            }
            $posted[$e['reference']] = $row;
        }

        return [
            'screen' => $screen,
            'tabs' => $tabs,
            'tab' => array_key_exists($screen->tab, Screen::TABS) ? $screen->tab : 'dashboard',
            'svc' => $svc,
            'entries' => $entries,
            'audit' => $audit,
            'analysis' => $svc->analysis($entries, $audit),
            'reports' => $this->reports(),
            'accountRows' => Screen::canAccounts() ? $screen->accountRows() : [],
            'parties' => $parties,
            'stockGroups' => $stock,
            'typedStock' => Screen::canStock() ? $screen->typedStock() : ['lines' => [], 'metals' => [], 'error' => null],
            'bars' => collect(array_keys(self::INPUTS))->mapWithKeys(fn ($t) => [$t => [
                'html' => (string) $screen->postBarHtml($t),
                'can' => $screen->canPost($t),
                'confirm' => $this->confirmText($screen, $t),
            ]])->all(),
            'posted' => $posted,
            'closingPassword' => ClosingDate::instance()->configured() && ClosingDate::instance()->passwordSet(),
            'stockPosted' => session('ob_stock_posted'),
            'gramRate' => $this->gramRate($screen),
        ];
    }

    /** The five opening balance reports, each linked to its Classic page for a user who may open it. */
    private function reports(): array
    {
        $cards = [];
        foreach (Register::REPORTS as $slug => [$title, $description]) {
            $path = OpeningBalanceReports::CLASSIC[$slug] ?? null;
            $open = $path !== null && LegacyAccess::allows(EnsureAllowedUrl::legacyPages($path));
            $cards[] = ['slug' => $slug, 'title' => $title, 'description' => $description, 'url' => $open ? url('/'.$path) : null];
        }

        return $cards;
    }

    /** The panel's confirmation text of a post (the same words, not a copy). */
    private function confirmText(Screen $screen, string $tab): string
    {
        return $screen->confirmText($tab);
    }

    /** The closing-date password a metal opening's delete needs ('' none, otherwise the message). */
    private function deletePassword(int $id): ?string
    {
        $closing = ClosingDate::instance();
        $blocking = $closing->blocking($closing->deleteChecks(LegacyDeleter::OPENING, $id));

        return $blocking !== null && empty($blocking['filed']) && $closing->passwordSet() ? $closing->message($blocking) : null;
    }

    /** Posted openings > View: the panel's read-only view, for the modal. */
    private function viewOpening(Screen $screen, string $reference)
    {
        $entry = $screen->entryOf($reference);

        return response()->json([
            'title' => $entry ? ($entry['kind'] === Register::METAL ? 'Opening stock ' : 'Opening balance ').$entry['reference'] : 'Opening',
            'html' => view('filament.pages.openings.opening-balance-view', ['entry' => $entry, 'page' => $screen, 'audit' => $screen->service()->audit(), 'classic' => true])->render(),
        ]);
    }

    // ------------------------------------------------------------------ the post bars (as the panel updates them while typing)

    private function preview(Request $request)
    {
        $screen = $this->screen($request);
        $this->fill($screen, $request->all());
        $tab = (string) $request->input('preview');
        if (! array_key_exists($tab, self::INPUTS)) {
            return response()->json(['error' => 'Unknown tab'], 422);
        }

        $out = ['html' => (string) $screen->postBarHtml($tab), 'can' => $screen->canPost($tab), 'confirm' => $this->confirmText($screen, $tab)];
        if ($tab === 'stock') {
            $wt = $screen->weightAccuracy();
            $typed = $screen->typedStock();
            $out['lines'] = [];
            foreach ($typed['lines'] as $line) {
                $out['lines'][$line['item_id']] = [
                    'gweight' => number_format($line['gweight'], $wt).' g',
                    'pweight' => number_format($line['pweight'], $wt).' g',
                    'making' => $screen->money($line['totalmaking']),
                ];
            }
            $out['rate_g'] = $this->gramRate($screen);
            $out['metals'] = array_map(fn (array $m) => number_format($m['gweight'], $wt).' g · pure '.number_format($m['pweight'], $wt).' g', $typed['metals']);
        }

        return response()->json($out);
    }

    // ------------------------------------------------------------------ posting

    private function post(Request $request)
    {
        $screen = $this->screen($request);
        $this->fill($screen, $request->all());
        $tab = (string) $request->input('post');
        $keep = fn (bool $all) => $this->keptInput($request, $all ? null : $tab);

        if (! array_key_exists($tab, self::INPUTS)) {
            return redirect($this->url($screen, 'dashboard'))->with('swal', ['title' => 'Nothing was posted', 'text' => 'Choose a tab to post.', 'icon' => 'error']);
        }
        $back = $this->url($screen, $tab);

        if ($repeat = FormOnce::repeat($request, self::FORM, $back)) {
            return $repeat;
        }

        [$result, $notes] = $this->capture(fn () => match ($tab) {
            'accounts' => $screen->postAccounts(),
            'parties' => $screen->postParties(),
            'stock' => $screen->postStock($request->input('closing_password')),
        });

        if ($result === null) {
            FormOnce::release();

            return redirect($back)->withInput($keep(true))->with('swal', $this->swal($notes, 'Nothing was posted'));
        }

        $response = redirect($back)->withInput($keep(false));
        $swal = $this->swal($notes, 'Opening balances posted');
        if ($tab === 'stock' && $result > 0) {
            $barcodes = (int) DB::table('tbl_item_barcode')->where('in_type', ExchangeMath::OPENING_IN_TYPE)->where('in_ref_id', $result)->count();
            $print = $barcodes > 0 ? url('/barcodeitemsshow?type='.ExchangeMath::OPENING_IN_TYPE.'&id='.$result) : null;
            if ($print !== null) {
                $swal += ['url' => $print, 'link' => 'Print tags'];
            }
            $response->with('ob_stock_posted', ['id' => (int) $result, 'reference' => Register::reference(Register::METAL, (int) $result), 'print' => $print]);
        }

        $result > 0 ? FormOnce::done('The opening balances', $back) : FormOnce::release();

        return $response->with('swal', $swal);
    }

    /** What comes back to the form: every tab's typed rows, less the tab just posted. */
    private function keptInput(Request $request, ?string $posted): array
    {
        $input = $request->except(['_token', FormOnce::FIELD, 'closing_password', 'do', 'post']);
        if ($posted !== null) {
            data_forget($input, self::INPUTS[$posted]);
        }

        return $input;
    }

    /**
     * Run a panel method and collect the notifications it sends (Filament keeps them in the session for its
     * next page); the panel's own pending notifications are left as they were.
     *
     * @return array{0: mixed, 1: list<array<string, mixed>>}
     */
    private function capture(callable $run): array
    {
        $pending = session()->pull('filament.notifications', []);
        try {
            $result = $run();
        } catch (Throwable $e) {
            report($e);
            $result = null;
            session()->push('filament.notifications', ['status' => 'danger', 'title' => 'Nothing was saved', 'body' => $e->getMessage()]);
        } finally {
            $notes = (array) session()->pull('filament.notifications', []);
            if ($pending !== []) {
                session()->put('filament.notifications', $pending);
            }
        }

        return [$result, $notes];
    }

    /** The panel's notification as the Classic SweetAlert (the first danger one, else the last one). */
    private function swal(array $notes, string $fallback): array
    {
        $note = collect($notes)->first(fn ($n) => ($n['status'] ?? null) === 'danger') ?? (end($notes) ?: null);
        if ($note === null) {
            return ['title' => $fallback, 'text' => '', 'icon' => 'info'];
        }
        $icon = match ($note['status'] ?? 'info') {
            'danger' => 'error',
            'success' => 'success',
            'warning' => 'warning',
            default => 'info',
        };

        return [
            'title' => html_entity_decode(strip_tags((string) ($note['title'] ?? $fallback))),
            'text' => html_entity_decode(strip_tags((string) ($note['body'] ?? ''))),
            'icon' => $icon,
        ];
    }

    // ------------------------------------------------------------------ Posted openings > Delete

    /** The panel's Delete (removeOpeningAction): the same checks, saves, audit reason and closing-date guard. */
    private function delete(Request $request)
    {
        $screen = $this->screen($request);
        $back = $this->url($screen, 'posted');
        $fail = fn (string $text, string $title = 'Nothing was deleted') => redirect($back)->with('swal', ['title' => $title, 'text' => $text, 'icon' => 'error']);

        $e = $screen->entryOf((string) $request->input('ref'));
        if (! $e || ! $screen->canRemove($e)) {
            return $fail('This opening cannot be deleted here.');
        }
        if (($block = $screen->removeBlock($e)) !== null) {
            return $fail('This opening cannot be deleted: '.$block);
        }
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            return $fail('Write a reason for deleting the opening.');
        }
        $reason = mb_substr($reason, 0, 1000);

        if ($repeat = FormOnce::repeat($request, self::FORM, $back)) {
            return $repeat;
        }

        [$done, $notes] = $this->capture(function () use ($e, $reason, $request) {
            if ($e['kind'] === Register::METAL) {
                if (! ClosingDateFields::authorizeDeleteWith(LegacyDeleter::OPENING, $e['id'], ['void_reason' => $reason, 'closing_password' => $request->input('closing_password')])) {
                    return null;
                }
                DB::transaction(function () use ($e, $reason) {
                    app(LegacyDeleter::class)->delete(LegacyDeleter::OPENING, $e['id'], Legacy::userId());
                    Register::keepReason(Register::METAL, $e['id'], 'Deleted', $reason);
                });
            } elseif ($e['kind'] === Register::ACCOUNT) {
                $account = Account::query()->findOrFail($e['id']);
                DB::transaction(function () use ($account, $reason) {
                    // somebody who opened its Edit Account Opening window since: refused, naming them
                    EditGuard::guardLock('account_opening', $account->getKey(), null, 'Nothing was deleted.');
                    AccountOpeningAction::save($account, ['currency_opening_balance' => 0, 'currency' => (int) $account->currency, 'opening_edit_date' => substr((string) $account->opening_edit_date, 0, 10) ?: null, 'opening_from_party' => 0]);
                    Register::keepReason(Register::ACCOUNT, (int) $account->getKey(), 'Edited', $reason);
                });
            } else {
                $party = Party::query()->findOrFail($e['id']);
                DB::transaction(function () use ($party, $reason) {
                    EditGuard::guardLock('party_opening', $party->getKey(), null, 'Nothing was deleted.');
                    PartyOpeningAction::save($party, [
                        'currency_opening_balance' => 0, 'currency_opening_creditdebit' => (int) $party->currency_opening_creditdebit,
                        'currency' => (int) $party->currency,
                        'metal_opening_balance' => 0, 'metal_opening_creditdebit' => (int) $party->metal_opening_creditdebit,
                        'metal_opening_metal_type_id' => $party->metal_opening_metal_type_id, 'opening_from_party' => 0,
                    ]);
                    Register::keepReason(Register::PARTY, (int) $party->getKey(), 'Edited', $reason);
                });
            }

            return true;
        });

        if ($done === null) {
            FormOnce::release();

            return redirect($back)->with('swal', $this->swal($notes, 'Nothing was deleted'));
        }

        FormOnce::done('The delete', $back);

        return redirect($back)->with('swal', ['title' => $e['reference'].' deleted', 'text' => 'The audit log keeps it, with your reason.', 'icon' => 'success']);
    }
}

<?php

namespace App\Filament\Support;

use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Pages\BasePage;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\ComponentHook;
use Throwable;

/**
 * PORT-ERA ADDITION: a Filament pop-up or page that creates something saves it once, even on a bad
 * connection (the panel's counterpart of App\Support\FormOnce for the Classic forms).
 *
 * Incident (awjb12, 2026-12-09): Enter Currency Transaction saved the same payment twice, one second
 * apart. When the answer to Save is lost (slow or broken connection), Livewire shows no error: it turns
 * Save back on and leaves the screen as it was, so a second press (or the browser re-sending the
 * request) reaches the server with the very same screen and saves it again.
 *
 * The screen carries a one-time token that the server hands out and a repeat sends back unchanged:
 *
 *  - pop-ups: every mounted action gets one in its entry of `mountedActions`; its submit
 *    (callMountedAction) uses it;
 *  - full pages (Create Bill, Enter Bank Transfer, ...): the page gets one in its Livewire memo; every
 *    call of the page (create, createAnother, an action that saves without a pop-up, ...) uses it, so
 *    pressing Save & New after a lost Save & Close is a repeat too.
 *
 * The call claims its key with an atomic Cache::add() before it runs:
 *
 *  - the first call runs; when it created something (inserted a row into a table that is not a log,
 *    see NOT_CREATED) the key is marked done and the screen gets a new token for its next save;
 *    otherwise (validation errors, a refusal, an edit, a print) the key is given back;
 *  - a repeat does not run: a pop-up closes with "Already saved"; a page goes where the first save went
 *    (or opens again, empty, after Save & New) with "Already saved"; while the first call is still
 *    running past the wait, the screen stays as it is with "Still saving".
 *
 * A screen opened before this guard has no token and saves as before.
 */
class FilamentSaveOnce extends ComponentHook
{
    /** The key of the token in a `mountedActions` entry and in a page's memo. */
    public const KEY = 'save_once';

    /** How long a repeat waits for the first call to finish, in milliseconds (tests shorten it). */
    public static int $waitMs = 20000;

    protected const POLL_MS = 250;

    /** How long a done key is remembered, and how long a pending one is held if its request dies. */
    protected const DONE_TTL = 6 * 3600;

    protected const PENDING_TTL = 600;

    /** Tables an insert into does not count as "created": caches, sessions, queues, edit locks and logs. */
    protected const NOT_CREATED = '~^(cache|cache_locks|sessions|jobs|job_batches|failed_jobs|notifications|tbl_edit_presence|tbl_change_log|tbl_ip_block_log|tbl_ai_\w+|\w+_audit)$~i';

    /** Keys claimed by this request and not finished yet. */
    protected static array $claimed = [];

    /** @var array{count: int, mark: int, base: int}|null The inserts of the running call. */
    protected static ?array $inserts = null;

    /** The page's token in this request: from its memo, or new for a page just opened. */
    protected ?string $pageToken = null;

    /** @param  array<string, mixed>  $memo */
    public function hydrate(array $memo): void
    {
        $token = $memo[self::KEY] ?? null;
        $this->pageToken = is_string($token) && Str::isUuid($token) ? $token : null;
    }

    /**
     * A call of a pop-up or a page: claim its key first; a repeat is answered without running it.
     *
     * @param  array<int, mixed>  $params
     */
    public function call(string $method, array $params, callable $returnEarly): ?callable
    {
        if (str_starts_with($method, 'callMounted')) {
            return $this->popupCall($returnEarly);
        }

        if ($this->component instanceof BasePage && ! str_starts_with($method, '$')) {
            return $this->pageCall($returnEarly);
        }

        return null;
    }

    /** Every pop-up opened in this request gets its token; the page passes its own on. */
    public function dehydrate($context): void
    {
        if (is_array($this->component->mountedActions ?? null)) {
            foreach ($this->component->mountedActions as $index => $entry) {
                if (is_array($entry) && empty($entry[self::KEY])) {
                    $this->component->mountedActions[$index][self::KEY] = (string) Str::uuid();
                }
            }
        }

        if ($this->component instanceof BasePage) {
            $context->addMemo(self::KEY, $this->pageToken ??= (string) Str::uuid());
        }
    }

    /** The cache key of one user's token. */
    public static function cacheKey(int $userId, string $token): string
    {
        return 'filament-once:'.$userId.':'.$token;
    }

    /** The submit of the pop-up on top. */
    protected function popupCall(callable $returnEarly): ?callable
    {
        if (! is_array($this->component->mountedActions ?? null)) {
            return null;
        }

        $index = array_key_last($this->component->mountedActions);
        $token = $index === null ? null : ($this->component->mountedActions[$index][self::KEY] ?? null);
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null; // opened before this guard
        }

        $key = self::cacheKey((int) Legacy::userId(), $token);
        if (($first = self::claim($key)) !== null) {
            $this->answerPopupRepeat($first);
            $returnEarly();

            return null;
        }

        $action = $this->mountedAction();
        self::watchInserts();

        return function () use ($key, $index, $action): void {
            if (! self::finish($key, fn () => self::popupLabel($action))) {
                return;
            }

            // Save & New / Create another: the pop-up stays open for the next entry, which is a new save
            if (isset($this->component->mountedActions[$index])) {
                $this->component->mountedActions[$index][self::KEY] = (string) Str::uuid();
            }
        };
    }

    /** A call of a full page (its form's Save, an action that saves without a pop-up, ...). */
    protected function pageCall(callable $returnEarly): ?callable
    {
        if ($this->pageToken === null) {
            return null; // opened before this guard
        }

        $key = self::cacheKey((int) Legacy::userId(), $this->pageToken);
        if (($first = self::claim($key)) !== null) {
            $this->answerPageRepeat($first);
            $returnEarly();

            return null;
        }

        self::watchInserts();

        return function () use ($key): void {
            $url = $this->storeGet('redirect');
            if (self::finish($key, fn () => $this->pageLabel(), is_string($url) ? $url : null)) {
                // the next save of this page (after Save & New, or another call) is a new one
                $this->pageToken = (string) Str::uuid();
            }
        };
    }

    /**
     * Claim $key: null when this call is the first (go on), otherwise what the first left: a done
     * entry, or a pending one still running after the wait.
     *
     * @return array{state: string, label?: string, url?: string|null}|null
     */
    protected static function claim(string $key): ?array
    {
        $deadline = microtime(true) + self::$waitMs / 1000;

        while (true) {
            if (Cache::add($key, ['state' => 'pending'], self::PENDING_TTL)) {
                self::$claimed[$key] = true;
                // an exception nobody catches still gives the key back
                app()->terminating(fn () => self::release($key));

                return null;
            }

            $first = Cache::get($key);
            if (! is_array($first)) {
                continue; // given back in the meantime: claim it again
            }
            if (($first['state'] ?? null) === 'done' || microtime(true) >= $deadline) {
                return $first;
            }

            usleep(self::POLL_MS * 1000);
        }
    }

    /**
     * The call has run: done when it created something (a repeat is told "$label is saved" and sent to
     * $url), otherwise the key is given back. Whether it was done.
     *
     * @param  callable(): string  $label
     */
    protected static function finish(string $key, callable $label, ?string $url = null): bool
    {
        $created = (self::$inserts['count'] ?? 0) > 0;
        self::$inserts = null;

        if (! $created) {
            self::release($key);

            return false;
        }

        Cache::put($key, ['state' => 'done', 'label' => $label(), 'url' => $url], self::DONE_TTL);
        unset(self::$claimed[$key]);

        return true;
    }

    /** The call saved nothing (or failed): give the key back so the screen can be submitted again. */
    protected static function release(string $key): void
    {
        if (isset(self::$claimed[$key])) {
            Cache::forget($key);
            unset(self::$claimed[$key]);
        }
    }

    /** @param  array{state: string, label?: string}  $first */
    protected function answerPopupRepeat(array $first): void
    {
        if (($first['state'] ?? null) !== 'done') {
            self::stillSaving();

            return;
        }

        // the first submit closed (or reset) the pop-up, but its answer never reached this screen
        if (method_exists($this->component, 'unmountAction')) {
            $this->component->unmountAction(cancelParentActions: false);
        }

        self::alreadySaved($first);
    }

    /** @param  array{state: string, label?: string, url?: string|null}  $first */
    protected function answerPageRepeat(array $first): void
    {
        if (($first['state'] ?? null) !== 'done') {
            self::stillSaving();

            return;
        }

        // where the first save went; after Save & New, this page again, empty
        $url = $first['url'] ?? null;
        $url = is_string($url) && $url !== '' ? $url : (request()->header('referer') ?: url()->previous());
        if (method_exists($this->component, 'redirect')) {
            $this->component->redirect($url);
        }

        self::alreadySaved($first);
    }

    /** @param  array{label?: string}  $first */
    protected static function alreadySaved(array $first): void
    {
        Notification::make()
            ->info()
            ->title('Already saved')
            ->body(($first['label'] ?? 'It').' is saved. Save was pressed again before the first answer arrived (slow or broken connection), but it was saved only once.')
            ->persistent()
            ->send();
    }

    protected static function stillSaving(): void
    {
        Notification::make()
            ->warning()
            ->title('Still saving')
            ->body('This is still being saved from the first click. Check the list before entering it again.')
            ->persistent()
            ->send();
    }

    protected static function popupLabel(?Action $action): string
    {
        $label = $action ? trim(strip_tags((string) $action->getModalHeading())) : '';
        $record = $action instanceof CreateAction ? $action->getRecord()?->getKey() : null;

        return ($label !== '' ? $label : 'It').($record !== null ? ' (#'.$record.')' : '');
    }

    protected function pageLabel(): string
    {
        try {
            $label = trim(strip_tags((string) $this->component->getTitle()));
            $record = $this->component instanceof CreateRecord ? $this->component->getRecord()?->getKey() : null;
        } catch (Throwable) {
            $label = '';
            $record = null;
        }

        return ($label !== '' ? $label : 'It').($record !== null ? ' (#'.$record.')' : '');
    }

    protected function mountedAction(): ?Action
    {
        try {
            return method_exists($this->component, 'getMountedAction') ? $this->component->getMountedAction() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Counts the inserts of the running call into document tables; a rollback takes them back. */
    protected static function watchInserts(): void
    {
        self::$inserts = ['count' => 0, 'mark' => 0, 'base' => DB::transactionLevel()];

        // once per application (a test boots a new one for every test)
        if (app()->bound('ej.filament-save-once.listening')) {
            return;
        }
        app()->instance('ej.filament-save-once.listening', true);

        DB::listen(function (QueryExecuted $query): void {
            if (self::$inserts !== null
                && preg_match('~^\s*(?:insert|replace)\s+(?:ignore\s+)?(?:into\s+)?`?(\w+)`?~i', $query->sql, $match)
                && ! preg_match(self::NOT_CREATED, $match[1])) {
                self::$inserts['count']++;
            }
        });
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            if (self::$inserts !== null && $event->connection->transactionLevel() === self::$inserts['base'] + 1) {
                self::$inserts['mark'] = self::$inserts['count'];
            }
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            if (self::$inserts !== null && $event->connection->transactionLevel() === self::$inserts['base']) {
                self::$inserts['count'] = self::$inserts['mark'];
            }
        });
    }
}

<?php

namespace App\Filament\Support;

use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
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
 * PORT-ERA ADDITION: a Filament pop-up that creates something saves it once, even on a bad connection
 * (the panel's counterpart of App\Support\FormOnce for the Classic forms).
 *
 * Incident (awjb12, 2026-12-09): Enter Currency Transaction saved the same payment twice, one second
 * apart. When the answer to Save is lost (slow or broken connection), Livewire shows no error: it turns
 * Save back on and leaves the pop-up open with the same data, so a second press (or the browser
 * re-sending the request) reaches the server with the very same pop-up and saves it again.
 *
 * Every mounted action gets a one-time token in its entry of `mountedActions` (dehydrate()). Its
 * submit (callMountedAction) claims the token with an atomic Cache::add() before it runs:
 *
 *  - the first submit runs; when it created something (inserted a row into a table that is not a log,
 *    see CREATES) the token is marked done; otherwise (validation errors, a refusal, a print) it is
 *    given back so the pop-up can be submitted again;
 *  - a repeat of the same pop-up does not run: it closes the pop-up with "Already saved", or, while the
 *    first submit is still running past the wait, keeps it open with "Still saving";
 *  - after a save the pop-up stays open only for Save & New / Create another: it gets a new token, so
 *    the next entry is saved normally.
 *
 * A pop-up opened before this guard has no token and saves as before. Edit and delete pop-ups write no
 * new document row and are not held back (App\Support\EditGuard already refuses a stale edit).
 */
class PopupSaveOnce extends ComponentHook
{
    /** The key of the token in a `mountedActions` entry. */
    public const KEY = 'save_once';

    /** How long a repeat waits for the first submit to finish, in milliseconds (tests shorten it). */
    public static int $waitMs = 20000;

    protected const POLL_MS = 250;

    /** How long a done token is remembered, and how long a pending one is held if its request dies. */
    protected const DONE_TTL = 6 * 3600;

    protected const PENDING_TTL = 600;

    /** Tables an insert into does not count as "created": caches, sessions, queues, edit locks and logs. */
    protected const NOT_CREATED = '~^(cache|cache_locks|sessions|jobs|job_batches|failed_jobs|notifications|tbl_edit_presence|tbl_change_log|tbl_ip_block_log|tbl_ai_\w+|\w+_audit)$~i';

    /** Keys claimed by this request and not finished yet. */
    protected static array $claimed = [];

    /** @var array{count: int, mark: int, base: int}|null The inserts of the running submit. */
    protected static ?array $inserts = null;

    /**
     * A submit of a mounted pop-up: claim its token first; a repeat is answered without running it.
     *
     * @param  array<int, mixed>  $params
     */
    public function call(string $method, array $params, callable $returnEarly): ?callable
    {
        if (! str_starts_with($method, 'callMounted') || ! is_array($this->component->mountedActions ?? null)) {
            return null;
        }

        $index = array_key_last($this->component->mountedActions);
        $token = $index === null ? null : ($this->component->mountedActions[$index][self::KEY] ?? null);
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null; // opened before this guard
        }

        $key = self::cacheKey((int) Legacy::userId(), $token);
        if (($first = self::claim($key)) !== null) {
            $this->answerRepeat($first);
            $returnEarly();

            return null;
        }

        $action = $this->mountedAction();
        self::watchInserts();

        return function () use ($key, $index, $action): void {
            $created = (self::$inserts['count'] ?? 0) > 0;
            self::$inserts = null;

            if (! $created) {
                self::release($key);

                return;
            }

            self::done($key, $action);
            // Save & New / Create another: the pop-up stays open for the next entry, which is a new save
            if (isset($this->component->mountedActions[$index])) {
                $this->component->mountedActions[$index][self::KEY] = (string) Str::uuid();
            }
        };
    }

    /** Every pop-up opened in this request gets its token. */
    public function dehydrate(): void
    {
        if (! is_array($this->component->mountedActions ?? null)) {
            return;
        }

        foreach ($this->component->mountedActions as $index => $entry) {
            if (is_array($entry) && empty($entry[self::KEY])) {
                $this->component->mountedActions[$index][self::KEY] = (string) Str::uuid();
            }
        }
    }

    /** The cache key of one user's token. */
    public static function cacheKey(int $userId, string $token): string
    {
        return 'popup-once:'.$userId.':'.$token;
    }

    /**
     * Claim $key: null when this submit is the first (go on), otherwise what the first left: a done
     * entry, or a pending one still running after the wait.
     *
     * @return array{state: string, label?: string}|null
     */
    protected static function claim(string $key): ?array
    {
        $deadline = microtime(true) + self::$waitMs / 1000;

        while (true) {
            if (Cache::add($key, ['state' => 'pending'], self::PENDING_TTL)) {
                self::$claimed[$key] = true;
                // an exception nobody catches still gives the token back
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

    /** The submit created something: a repeat of it is told "$label is saved". */
    protected static function done(string $key, ?Action $action): void
    {
        $label = $action ? trim(strip_tags((string) $action->getModalHeading())) : '';
        $record = $action instanceof CreateAction ? $action->getRecord()?->getKey() : null;

        Cache::put($key, [
            'state' => 'done',
            'label' => ($label !== '' ? $label : 'It').($record !== null ? ' (#'.$record.')' : ''),
        ], self::DONE_TTL);
        unset(self::$claimed[$key]);
    }

    /** The submit saved nothing (or failed): give the token back so the pop-up can be submitted again. */
    protected static function release(string $key): void
    {
        if (isset(self::$claimed[$key])) {
            Cache::forget($key);
            unset(self::$claimed[$key]);
        }
    }

    /** @param  array{state: string, label?: string}  $first */
    protected function answerRepeat(array $first): void
    {
        if (($first['state'] ?? null) !== 'done') {
            Notification::make()
                ->warning()
                ->title('Still saving')
                ->body('This is still being saved from the first click. Check the list before entering it again.')
                ->persistent()
                ->send();

            return;
        }

        // the first submit closed (or reset) the pop-up, but its answer never reached this screen
        if (method_exists($this->component, 'unmountAction')) {
            $this->component->unmountAction(cancelParentActions: false);
        }

        Notification::make()
            ->info()
            ->title('Already saved')
            ->body(($first['label'] ?? 'It').' is saved. Save was pressed again before the first answer arrived (slow or broken connection), but it was saved only once.')
            ->persistent()
            ->send();
    }

    protected function mountedAction(): ?Action
    {
        try {
            return method_exists($this->component, 'getMountedAction') ? $this->component->getMountedAction() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Counts the inserts of the running submit into document tables; a rollback takes them back. */
    protected static function watchInserts(): void
    {
        self::$inserts = ['count' => 0, 'mark' => 0, 'base' => DB::transactionLevel()];

        // once per application (a test boots a new one for every test)
        if (app()->bound('ej.popup-save-once.listening')) {
            return;
        }
        app()->instance('ej.popup-save-once.listening', true);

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

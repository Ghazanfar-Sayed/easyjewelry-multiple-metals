<?php

namespace App\Filament\Resources\Journals\Pages\Concerns;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Support\ClosingDate;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Create / Edit Journal pages: the form state -> JournalEntryService header + lines, and its refusals
 * -> form errors / notifications (nothing is written when it refuses).
 *
 * Line keys: the dehydrated repeater state is a list (array_values), the raw state keeps the item
 * keys (UUIDs; 0, 1 … under Repeater::fake()) in the same order, so the lines are re-keyed with them
 * and a 'lines.<key>' error of the service lands on 'data.lines.<key>.<field>'.
 */
trait SavesJournalEntry
{
    protected function journalService(): JournalEntryService
    {
        return app(JournalEntryService::class);
    }

    /** @return array{date: mixed, branch?: int, currency: int, exchangerate: mixed, memo: string} */
    protected function journalHeader(array $data, bool $withBranch = true): array
    {
        $header = [
            'date' => $data['date'] ?? null,
            'currency' => (int) ($data['currency'] ?? 0),
            'exchangerate' => $data['exchangerate'] ?? null,
            'memo' => (string) ($data['memo'] ?? ''),
        ];
        if ($withBranch) {
            $header['branch'] = (int) ($data['branch'] ?? 0);
        }

        return $header;
    }

    /** The dehydrated lines keyed by their repeater item keys. */
    protected function journalLines(array $data): array
    {
        $lines = array_values((array) ($data['lines'] ?? []));
        $keys = array_keys((array) ($this->data['lines'] ?? []));

        return count($keys) === count($lines) ? array_combine($keys, $lines) : $lines;
    }

    /**
     * Run a service write; a refusal becomes form errors + a notification and halts the save.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    protected function journalWrite(callable $write): mixed
    {
        try {
            return $write();
        } catch (JournalEntryException $e) {
            if ($e->ctYear !== null) {
                CorporateTaxService::notifyLocked($e->ctYear, JournalEntryException::TITLE);
            } else {
                foreach ($e->errors as $field => $message) {
                    $this->addError($this->journalErrorPath((string) $field, (string) $message), $message);
                }
                Notification::make()->danger()->title(JournalEntryException::TITLE)->body($e->getMessage())->send();
            }
        } catch (ClosedPeriodException $e) {
            Notification::make()->danger()->title(ClosedPeriodException::TITLE)->body($e->getMessage())->persistent()->send();
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();
        }

        throw (new Halt)->rollBackDatabaseTransaction();
    }

    /** Service error key -> Livewire error path of the form field that shows it. */
    protected function journalErrorPath(string $field, string $message): string
    {
        if (str_starts_with($field, 'lines.')) {
            $key = substr($field, 6);
            $account = str_contains($message, 'account or a party') || str_contains($message, 'no longer exists');

            return 'data.lines.'.$key.'.'.($account ? 'account' : 'debit');
        }

        return 'data.'.$field;
    }

    /** Every row of the entry (not only its first): the stored dates / branches the closing date checks. */
    protected function journalStoredChecks(int|string $entryKey): array
    {
        $checks = [];
        foreach ($this->journalService()->entryRows($entryKey) as $row) {
            array_push($checks, ...ClosingDate::at($row->date, (int) $row->branch));
        }

        return $checks;
    }

    /** Any row id of an entry opens the entry: its first row (the Journal #). */
    protected function resolveEntryRecord(int|string $key): Model
    {
        return parent::resolveRecord($this->journalService()->entryKey($key) ?? $key);
    }
}

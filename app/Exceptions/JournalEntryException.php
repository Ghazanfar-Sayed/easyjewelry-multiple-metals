<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A journal entry was refused by App\Services\JournalEntryService (nothing was written): the lines do
 * not validate, the user may not post to that branch, the entry no longer exists, or it is the
 * Corporate Tax provision (CorporateTaxService::lockedJournal()).
 *
 * getMessage() is user-readable (all problems, one sentence each). $errors maps a field to its
 * message so a form can mark it: 'date', 'branch', 'currency', 'lines' (the entry as a whole) or
 * 'lines.<key>' (one line, <key> = its key in the lines array that was passed in). $ctYear is set when
 * the refusal is the Corporate Tax lock — link to CorporateTaxService::lockUrl($ctYear).
 *
 * The closing date and the concurrent-edit guard keep their own exceptions (ClosedPeriodException,
 * EditConflictException) so the existing UI handling (password field, "reload" notice) applies.
 */
class JournalEntryException extends RuntimeException
{
    public const TITLE = 'Not saved !';

    /**
     * @param  array<string, string>  $errors  field => message
     */
    public function __construct(string $message, public readonly array $errors = [], public readonly ?int $ctYear = null)
    {
        parent::__construct($message);
    }

    /** @param  array<string, string>  $errors */
    public static function fromErrors(array $errors): self
    {
        return new self(implode(' ', array_values($errors)), $errors);
    }
}

<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A create / edit / delete touches a transaction dated on or before its branch's closing date and the
 * request was not unlocked with the closing-date password (App\Support\ClosingDate::guard()).
 */
class ClosedPeriodException extends RuntimeException
{
    public const TITLE = 'Closed period !';

    /**
     * @param  array{date: string, branch: ?int, closing: string}  $blocking  the first closed check
     */
    public function __construct(string $message, public readonly array $blocking = [])
    {
        parent::__construct($message);
    }
}

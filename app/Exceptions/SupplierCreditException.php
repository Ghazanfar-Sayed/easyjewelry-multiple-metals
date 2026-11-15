<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A bill was saved with more supplier credit than it may use (App\Support\SupplierCredit::guard()):
 * more than the supplier's credit, more than the bill still owes, or another supplier's / branch's
 * credit. Thrown inside the saving transaction, so nothing was saved.
 */
class SupplierCreditException extends RuntimeException
{
    public const TITLE = 'Supplier credit not applied';
}

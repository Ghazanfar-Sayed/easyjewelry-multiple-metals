<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The barcodes of other branches on an invoice could not be transferred to its branch
 * (App\Services\BranchStockPull::pullMany()): nothing is saved. A Classic form post gets the
 * reason as a SweetAlert; Filament pages catch it and notify.
 */
class BranchStockPullException extends RuntimeException
{
    public const TITLE = 'Not saved';

    public function render()
    {
        return swal_redirect(self::TITLE, $this->getMessage());
    }
}

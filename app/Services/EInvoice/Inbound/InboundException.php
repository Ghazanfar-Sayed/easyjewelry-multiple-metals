<?php

namespace App\Services\EInvoice\Inbound;

use RuntimeException;

/** A received e-invoice that cannot be read or stored, or an action on it that is refused; the message says why. */
class InboundException extends RuntimeException
{
}

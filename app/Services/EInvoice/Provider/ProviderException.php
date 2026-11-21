<?php

namespace App\Services\EInvoice\Provider;

use RuntimeException;

/**
 * Base of the e-invoicing provider errors (provider-neutral). $code is the provider's own error code when it
 * sent one (e.g. "grant_not_active"), $httpStatus the HTTP status (0 = no response).
 */
class ProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $errorCode = null, public readonly int $httpStatus = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}

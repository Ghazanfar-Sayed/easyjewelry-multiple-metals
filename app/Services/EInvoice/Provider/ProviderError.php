<?php

namespace App\Services\EInvoice\Provider;

/**
 * Any other provider failure: a refused request (4xx, the provider's message), a server error (5xx), no answer
 * (timeout / connection). $retryable: the same request may succeed later.
 */
class ProviderError extends ProviderException
{
    public function __construct(string $message, ?string $errorCode = null, int $httpStatus = 0, public readonly bool $retryable = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, $errorCode, $httpStatus, $previous);
    }
}

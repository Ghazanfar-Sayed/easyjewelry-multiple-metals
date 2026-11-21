<?php

namespace App\Services\EInvoice\Provider;

/** Too many requests (HTTP 429) even after backing off; try again in $retryAfter seconds. */
class ProviderRateLimited extends ProviderException
{
    public function __construct(string $message, public readonly int $retryAfter = 60)
    {
        parent::__construct($message, 'rate_limited', 429);
    }
}

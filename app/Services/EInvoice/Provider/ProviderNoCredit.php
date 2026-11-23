<?php

namespace App\Services\EInvoice\Provider;

/**
 * The provider wants payment first (HTTP 402): no document credit left (a received document is held until one
 * is bought; $documentId names it) or no subscription.
 */
class ProviderNoCredit extends ProviderException
{
    public function __construct(string $message, ?string $errorCode = null, public readonly ?string $documentId = null)
    {
        parent::__construct($message, $errorCode, 402);
    }
}

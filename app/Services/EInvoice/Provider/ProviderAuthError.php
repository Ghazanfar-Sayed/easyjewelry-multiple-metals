<?php

namespace App\Services\EInvoice\Provider;

/** The provider refused the credentials (401) or the access (403: grant not active, missing scope …). */
class ProviderAuthError extends ProviderException
{
}

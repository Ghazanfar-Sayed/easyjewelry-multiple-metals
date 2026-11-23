<?php

namespace App\Services\EInvoice\Provider;

/** The provider has no API key (.env) or the shop has no taxpayer id (Settings) yet. */
class ProviderNotConfigured extends ProviderException
{
}

<?php

namespace App\Services\EInvoice\Provider;

/**
 * The configured e-invoicing ASP (config('einvoice.provider'), .env EINVOICE_PROVIDER). The ASP can be changed:
 *  1. write its connector (a class implementing EInvoiceProvider: its API, CHECKS and NOTES; SendsDocuments when it can send) and add it to PROVIDERS;
 *  2. in .env set EINVOICE_PROVIDER to its name and EINVOICE_ASP_API_KEY (EINVOICE_ASP_API_SECRET and
 *     EINVOICE_ASP_BASE_URL if needed);
 *  3. enter the shop's new taxpayer ID in Settings › Tax › E-invoicing and empty tbl_config.einvoice_inbound_cursor (the
 *     old ASP's place in its list).
 * Every screen says "ASP", never a company name; documents received keep the connector they came from (their
 * tbl_einvoice_inbound.provider).
 */
class ProviderFactory
{
    /** What every screen and message calls the ASP, whichever company it is. */
    public const ASP = 'ASP';

    /** connector name => class */
    public const PROVIDERS = [
        'wafeq' => WafeqProvider::class,
        'vyapar' => VyaparProvider::class,
        'sample' => SampleProvider::class,
    ];

    /** A test may put a fake / pre-built provider here (ProviderFactory::swap()). */
    private static ?EInvoiceProvider $swapped = null;

    /** @throws ProviderNotConfigured for an unknown provider name */
    public static function make(?string $name = null): EInvoiceProvider
    {
        if ($name === null && self::$swapped !== null) {
            return self::$swapped;
        }
        $name = strtolower(trim((string) ($name ?? config('einvoice.provider', 'wafeq'))));
        $class = self::PROVIDERS[$name] ?? null;
        if ($class === null) {
            throw new ProviderNotConfigured('Unknown e-invoicing provider "'.$name.'" (EINVOICE_PROVIDER in .env): use '.implode(' or ', array_keys(self::PROVIDERS)).'.');
        }

        return app($class);
    }

    /** Use $provider for make() until swap(null) (tests). */
    public static function swap(?EInvoiceProvider $provider): void
    {
        self::$swapped = $provider;
    }

    /** The configured connector name, whether or not it exists. */
    public static function configuredName(): string
    {
        return strtolower(trim((string) config('einvoice.provider', 'wafeq')));
    }

    /** The name to show for a stored / configured connector name: "Sample data" for the sample, else "ASP". */
    public static function labelOf(?string $name): string
    {
        return $name === SampleProvider::NAME ? SampleProvider::LABEL : self::ASP;
    }
}

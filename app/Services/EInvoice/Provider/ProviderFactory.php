<?php

namespace App\Services\EInvoice\Provider;

/**
 * The configured e-invoicing provider (config('einvoice.provider'), .env EINVOICE_PROVIDER). Switching provider =
 * a new adapter here + the .env change; documents received keep the provider they came from.
 */
class ProviderFactory
{
    /** name => adapter class */
    public const PROVIDERS = [
        'wafeq' => WafeqProvider::class,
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

    /** The configured provider name ('wafeq'), whether or not it exists. */
    public static function configuredName(): string
    {
        return strtolower(trim((string) config('einvoice.provider', 'wafeq')));
    }
}

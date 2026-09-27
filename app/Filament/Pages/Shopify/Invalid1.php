<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;

/**
 * Filament replacement for shopifyinvalid1.php — shopifyinvalid.php without the
 * two "Missing Description" checks (an unmatched SKU therefore falls through to
 * "Unmatched SKU", and a matched product with a short body_html is dropped).
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either; it stays reachable by URL for the roles that list
 * shopifyinvalid1.php in tbl_role.allowedurls.
 */
class Invalid1 extends Invalid
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Invalid (no description checks)';

    protected static ?string $title = 'Shopify — Invalid (no description checks)';

    protected static ?string $slug = 'shopify/invalid-1';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifyinvalid1');
    }

    protected function withDescriptionChecks(): bool
    {
        return false;
    }
}

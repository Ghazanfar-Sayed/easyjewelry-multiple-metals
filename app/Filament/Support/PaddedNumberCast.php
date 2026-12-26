<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

/**
 * A number shown with a fixed number of decimals (88 → 88.000) and read back as a number, for inputs whose figures
 * stand under each other. Only zeros are added: a figure with more decimals than that is shown as it is, so opening
 * and saving a form never changes it. Used in place of numeric()'s own cast, which drops the zeros again.
 */
final class PaddedNumberCast implements StateCast
{
    public function __construct(private int $decimals) {}

    public function get(mixed $state): ?float
    {
        return blank($state) ? null : InvoiceMath::num($state);
    }

    public function set(mixed $state): mixed
    {
        if (blank($state)) {
            return null;
        }
        if (! is_numeric($state) || abs(round((float) $state, $this->decimals) - (float) $state) >= 1e-9) {
            return $state;
        }

        return number_format((float) $state, $this->decimals, '.', '');
    }
}

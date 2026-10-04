<?php

namespace App\Filament\Pages\Support;

/**
 * Keeps a settings-style form page in a narrower, start-aligned column (max-width in
 * public/css/ej-filament-layout.css); every other page uses the panel's full width.
 */
trait HasReadableWidth
{
    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'ej-page-readable'];
    }
}

<?php

namespace App\Filament\Resources\Barcodes\Pages;

/** "Unavailable Barcodes" list page (legacy viewbarcodes.php?type=1): sold / returned / transferred out. */
class ListUnavailableBarcodes extends ListBarcodes
{
    public const AVAILABLE = 1;

    protected static ?string $title = 'Unavailable Barcodes';
}

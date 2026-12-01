<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Services\MetalRevaluationWriter as W;

/**
 * Edit a DRAFT non-barcoded revaluation — the panel twin of the classic
 * /metalrevaluationnonbarcode?id=. The aggregate grid of CreateNonBarcodeRevaluation, opened on
 * the draft (see EditsRevaluationDraft).
 */
class EditNonBarcodeRevaluation extends CreateNonBarcodeRevaluation
{
    use EditsRevaluationDraft;

    protected static function draftKind(): int
    {
        return W::KIND_NONBARCODE;
    }
}

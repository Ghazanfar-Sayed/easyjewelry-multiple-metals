<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Services\MetalRevaluationWriter as W;

/**
 * Edit a DRAFT barcoded revaluation — the panel twin of the classic /metalrevaluation?id=.
 * The barcode grid of CreateMetalRevaluation, opened on the draft (see EditsRevaluationDraft).
 */
class EditMetalRevaluation extends CreateMetalRevaluation
{
    use EditsRevaluationDraft;

    protected static function draftKind(): int
    {
        return W::KIND_BARCODE;
    }
}

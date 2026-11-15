<?php

namespace App\Http\Controllers\Pages\Concerns;

use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Edit Opening of a LOCKED opening for an administrator (EditopeningController): the page lists the
 * lines with their pieces and only the pieces still in stock can be corrected (OpeningPieceEditor,
 * shared with the panel). The form posts back to /editopening?id= with "saveeditopenning" and the
 * stored date, so the closing-date check (ClosingDateRules 'editopening') and the edit lock
 * (<x-edit-guard>, EnsureFreshEdit) apply as to the ordinary edit.
 */
trait EditsLockedOpeningPieces
{
    protected function lockedPiecesForm(int $id, object $opening)
    {
        $lines = OpeningPieceEditor::lines($id);

        return view('pages.editopening-pieces', [
            'id' => $id,
            'opening' => $opening,
            'lines' => $lines,
            'pagebranch' => $opening->branch,
        ]);
    }

    /** piece[<barcode id>][description|purity|gweight|gweighttag|unitmaking|totalmaking|remarks] */
    protected function saveLockedPieces(Request $request, int $id)
    {
        try {
            $result = OpeningPieceEditor::save($id, (array) $request->input('piece', []), Legacy::userId());
        } catch (ValidationException $e) {
            return swal_redirect('Please try again !', implode(' ', $e->errors()['pieces'] ?? []))->withInput();
        }

        if ($result['skipped'] !== []) {
            return swal_redirect('Saved', 'These pieces were sold, put on layaway or listed on Shopify and were not changed: '.implode(', ', $result['skipped']), 'warning', url('/viewopening?id='.$id));
        }

        return redirect('/viewopening?id='.$id);
    }
}

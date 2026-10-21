<?php

namespace App\Contracts;

/**
 * Side effects of posting a metal revaluation beyond the stock write itself.
 *
 * Release 1 binds this to App\Services\NullMetalRevaluationPosting (does nothing). Release 2 swaps
 * the binding for the implementation that posts the net making amount difference to tbl_journal as
 * a revaluation gain / loss. Taking only the document id keeps the contract stable: the poster
 * reads whatever header and detail columns it needs for itself.
 *
 * A bound no-op rather than a commented-out call, so the seam is real, compiled, tested code.
 */
interface PostsMetalRevaluation
{
    /** Called inside MetalRevaluationWriter::post()'s transaction, after stock has been written. */
    public function post(int $revaluationId, int $userId): void;
}

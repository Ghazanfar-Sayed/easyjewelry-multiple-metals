<?php

namespace App\Services;

use App\Contracts\PostsMetalRevaluation;

/**
 * Release 1: posting a revaluation moves stock and records an audit entry, but writes nothing to
 * the ledger. Replaced in release 2 by the tbl_journal gain / loss posting.
 */
final class NullMetalRevaluationPosting implements PostsMetalRevaluation
{
    public function post(int $revaluationId, int $userId): void
    {
        // no ledger effect yet - see App\Contracts\PostsMetalRevaluation
    }
}
